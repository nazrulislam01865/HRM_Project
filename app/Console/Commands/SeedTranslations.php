<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\TranslationApprovalService;
use Itqan\TranslationEngine\TranslationManager;
use Itqan\TranslationEngine\TranslationRegistry;

/**
 * Registers the screen wording (config/ui_text.php) with the translation engine and fills
 * the hand-written Chinese from database/translations/zh-CN.php where there is none yet.
 * Safe to run again: Chinese edited in Translations is never overwritten.
 */
class SeedTranslations extends Command
{
    protected $signature = 'hrm:translations-seed';

    protected $description = 'Register the screen wording for translation and fill the starter Chinese where missing';

    public function handle(TranslationManager $manager, TranslationApprovalService $approvals): int
    {
        if (! TranslationManager::ready()) {
            $this->error('Run php artisan migrate first.');

            return self::FAILURE;
        }

        // Register only: the AI translator is not called here.
        $manager->syncPageText(false);

        $filled = 0;
        foreach (['zh-CN'] as $locale) {
            $file = database_path("translations/{$locale}.php");
            $pairs = is_file($file) ? require $file : [];
            // Wording of the screens: English => translation, matched to its key through config/ui_text.php.
            foreach (['screens', 'extra'] as $group) {
                $json = database_path("translations/{$locale}.{$group}.json");
                $keyOf = collect(config("ui_text.{$group}", []))->mapWithKeys(fn ($e, $k) => [$e[0] => "{$group}.{$k}"])->all();
                foreach (is_file($json) ? json_decode(file_get_contents($json), true) : [] as $english => $value) {
                    if (isset($keyOf[$english])) {
                        $pairs[$keyOf[$english]] = $value;
                    }
                }
            }
            foreach ($pairs as $key => $value) {
                $source = TranslationSource::query()->where('source_type', TranslationRegistry::TYPE_PAGE_TEXT)
                    ->where('source_key', $key)->where('active', true)->first();
                if (! $source || Translation::query()->where('source_id', $source->id)->where('locale', $locale)->exists()) {
                    continue;
                }
                $approvals->saveManual($source, $locale, $value, null, null);
                $filled++;
            }
        }

        $this->info("Screen wording registered; {$filled} Chinese texts filled.");

        return self::SUCCESS;
    }
}
