<?php

namespace Itqan\TranslationEngine\Console;

use Illuminate\Console\Command;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\TranslationManager;
use Itqan\TranslationEngine\TranslationMemoryService;
use Itqan\TranslationEngine\TranslationRegistry;

/**
 * Registers all English fields and queues translations that are missing
 * (spec 3.1). Safe to run again: done work is never queued twice.
 */
class BackfillCommand extends Command
{
    protected $signature = 'translation:backfill
        {--dry-run : Only show what would be queued; change nothing}
        {--missing-only : Only queue missing work (this is always the case; kept for the guide)}
        {--locale= : Only this language, for example bn or zh-CN}
        {--limit= : Queue at most this many translations (a small test batch); run again for the rest}';

    protected $description = 'Queue translations for English that has none yet';

    public function handle(TranslationRegistry $registry, TranslationManager $manager): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $locale = $this->option('locale');

        if ($locale !== null && ! Language::query()->targets()->where('code', $locale)->exists()) {
            $this->error('Unknown language "'.$locale.'". Use one of: '.Language::query()->targets()->pluck('code')->implode(', '));

            return self::FAILURE;
        }

        if (! $dryRun && ! $manager->enabled()) {
            $this->error('Translation is switched off (TRANSLATION_ENABLED=false in .env). Nothing was queued.');
            $this->line('Use --dry-run to see what would be queued.');

            return self::FAILURE;
        }

        $locales = $locale ? [$locale] : null;
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $limitReached = false;
        $fields = $registry->all();
        $counts = ['fields' => count($fields), 'registered' => 0, 'queued' => 0, 'skipped' => 0];
        $perLocale = [];

        foreach ($fields as $field) {
            if (! $field->active) {
                $counts['skipped']++;
                if (! $dryRun) {
                    $manager->syncField($field, false);
                }

                continue;
            }

            if ($dryRun) {
                // Pretend the field is saved as it is now and see what would be missing.
                $source = TranslationSource::query()
                    ->where('source_type', $field->sourceType)
                    ->where('source_key', $field->sourceKey)
                    ->where('field', $field->field)
                    ->first();

                $hash = TranslationMemoryService::sourceHash($field->text);
                if (! $source || $source->source_hash !== $hash) {
                    $counts['registered']++;
                    $missing = $manager->targetLanguages()->pluck('code')->filter(fn ($c) => $locales === null || in_array($c, $locales, true))->all();
                } else {
                    $missing = array_map(fn ($r) => $r->locale, $manager->queueMissing($source, $locales, true));
                }
            } else {
                $manager->syncField($field, false);
                $source = TranslationSource::query()
                    ->where('source_type', $field->sourceType)
                    ->where('source_key', $field->sourceKey)
                    ->where('field', $field->field)
                    ->firstOrFail();
                if ($limit !== null && $counts['queued'] >= $limit) {
                    $limitReached = true;

                    continue;
                }

                $created = $manager->queueMissing($source, $locales);
                $manager->dispatch($created);
                $missing = array_map(fn ($r) => $r->locale, $created);
            }

            foreach ($missing as $code) {
                $perLocale[$code] = ($perLocale[$code] ?? 0) + 1;
                $counts['queued']++;
            }
        }

        $this->table(['Language', $dryRun ? 'Would queue' : 'Queued'], collect($perLocale)->map(fn ($n, $code) => [$code, $n])->values()->all() ?: [['—', 0]]);
        $this->line('Fields checked: '.$counts['fields'].' ('.$counts['skipped'].' skipped: empty, hidden or only numbers).');

        if ($limitReached) {
            $this->warn('Stopped at the limit of '.$limit.'. Check the results in Admin > Translations, then run the command again for the rest.');
        }

        if ($dryRun) {
            $this->line('Dry run: nothing was saved, queued or sent to the translator.');
        } else {
            $this->line('Queued work runs in the background worker. Saved translations are reused before anything is sent to the translator.');
            $this->line('Check progress with: php artisan translation:status');
        }

        return self::SUCCESS;
    }
}
