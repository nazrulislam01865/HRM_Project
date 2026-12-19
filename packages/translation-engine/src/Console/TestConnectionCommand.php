<?php

namespace Itqan\TranslationEngine\Console;

use Illuminate\Console\Command;
use Itqan\TranslationEngine\Providers\OpenAiTranslationProvider;

/**
 * Checks the translator's key and model without translating anything and
 * without cost (API standard item 26). Same as "Test connection" in the admin.
 * With --fallback it checks the backup translator instead.
 */
class TestConnectionCommand extends Command
{
    protected $signature = 'translation:test-connection {--fallback : Check the backup translator (TRANSLATION_FALLBACK_*) instead}';

    protected $description = 'Check the translator API key and model (free, translates nothing)';

    public function handle(OpenAiTranslationProvider $provider): int
    {
        $backup = (bool) $this->option('fallback');
        $prefix = $backup ? 'TRANSLATION_FALLBACK_API_' : 'TRANSLATION_API_';
        $settings = $backup ? 'translation.fallback.' : 'translation.api.';

        if ($backup && config('translation.fallback.driver') !== 'openai_compatible') {
            $this->error('No backup translator is set up. Set TRANSLATION_FALLBACK_DRIVER=openai_compatible and its key, URL and model in .env, then run: php artisan config:clear');

            return self::FAILURE;
        }

        foreach (['KEY' => 'key', 'URL' => 'url'] as $env => $setting) {
            if ((string) config($settings.$setting) === '') {
                $this->error($prefix.$env.' is empty in .env. Add it, then run: php artisan config:clear');

                return self::FAILURE;
            }
        }

        $result = ($backup ? OpenAiTranslationProvider::fallback() : $provider)->testConnection();

        if ($result['ok']) {
            $this->info($result['message']);
        } else {
            $this->error($result['message']);
        }

        if ($result['correlation_id']) {
            $this->line('Tracking ID: '.$result['correlation_id']);
        }

        if ($result['ok'] && config('translation.driver') !== 'openai') {
            $this->warn('The key works, but the site still uses the demo translator. Set TRANSLATION_DRIVER=openai in .env to use it.');
        }

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
