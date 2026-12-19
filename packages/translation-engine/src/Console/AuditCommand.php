<?php

namespace Itqan\TranslationEngine\Console;

use Illuminate\Console\Command;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\TranslationMemoryService;
use Itqan\TranslationEngine\TranslationRegistry;

/**
 * Lists every English field the site would translate, with a rough size.
 * Read only: it changes nothing and never calls the translator.
 */
class AuditCommand extends Command
{
    protected $signature = 'translation:audit {--details : List every field, not only the totals per part of the site}';

    protected $description = 'List the English fields that will be translated (read only, no translator calls)';

    public function handle(TranslationRegistry $registry): int
    {
        $fields = $registry->all();
        $saved = TranslationSource::query()->get()->keyBy(fn ($s) => $s->source_type.':'.$s->source_key.':'.$s->field);
        $languages = Language::query()->targets()->where('auto_translate', true)->ordered()->pluck('code')->all();

        $groups = [];
        $detail = [];
        $totals = ['fields' => 0, 'translate' => 0, 'skipped' => 0, 'characters' => 0, 'words' => 0, 'new' => 0, 'changed' => 0];

        foreach ($fields as $field) {
            $group = $field->groupKey;
            $groups[$group] ??= ['fields' => 0, 'translate' => 0, 'skipped' => 0, 'characters' => 0, 'words' => 0];
            $groups[$group]['fields']++;
            $totals['fields']++;

            if (! $field->active) {
                $groups[$group]['skipped']++;
                $totals['skipped']++;

                continue;
            }

            $plain = strip_tags($field->text);
            $characters = mb_strlen($plain);
            $words = count(preg_split('/\s+/u', trim($plain), -1, PREG_SPLIT_NO_EMPTY));

            $groups[$group]['translate']++;
            $groups[$group]['characters'] += $characters;
            $groups[$group]['words'] += $words;
            $totals['translate']++;
            $totals['characters'] += $characters;
            $totals['words'] += $words;

            $existing = $saved->get($field->identity());
            $state = match (true) {
                $existing === null => 'new',
                $existing->source_hash !== TranslationMemoryService::sourceHash($field->text) => 'changed',
                default => 'saved',
            };
            if ($state !== 'saved') {
                $totals[$state]++;
            }

            $detail[] = [$field->label, $field->format, $field->contextKey, $characters, $state];
        }

        $this->info('English fields the site translates');
        $this->table(
            ['Part of the site', 'Fields', 'To translate', 'Skipped', 'Words', 'Characters'],
            collect($groups)->map(fn ($g, $key) => [$key, $g['fields'], $g['translate'], $g['skipped'], $g['words'], $g['characters']])->values()->all()
        );

        if ($this->option('details')) {
            $this->table(['Field', 'Format', 'Context', 'Characters', 'State'], $detail);
        }

        $this->line('Total: '.$totals['translate'].' fields to translate ('.$totals['words'].' words, '.$totals['characters'].' characters).');
        $this->line('Skipped: '.$totals['skipped'].' (empty, hidden, or only numbers or symbols).');
        $this->line('Not yet registered: '.$totals['new'].' new, '.$totals['changed'].' changed since last registered.');
        $this->line('Languages: '.($languages ? implode(', ', $languages) : 'none switched on'));

        // Very rough: about 4 English characters per token in, Bangla and Chinese
        // need roughly 2–3 times as many tokens out, plus instructions per field.
        $perLanguage = (int) round($totals['characters'] / 4 * 3.5 + $totals['translate'] * 150);
        $this->line('Rough size of a full first run: about '.number_format($perLanguage).' tokens per language, '
            .number_format($perLanguage * max(1, count($languages))).' in total. Saved translations are never paid for twice.');
        $this->line('Nothing was changed and no translator was called.');

        return self::SUCCESS;
    }
}
