<?php

namespace Itqan\TranslationEngine\Console;

use Illuminate\Console\Command;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\TranslationManager;
use Itqan\TranslationEngine\TranslationOverview;

class RetryFailedCommand extends Command
{
    protected $signature = 'translation:retry-failed {--locale= : Only this language}';

    protected $description = 'Queue failed translations again (suggestions an admin turned down are not repeated)';

    public function handle(TranslationOverview $overview, TranslationManager $manager): int
    {
        if (! $manager->enabled()) {
            $this->error('Translation is switched off (TRANSLATION_ENABLED=false). Nothing was queued.');

            return self::FAILURE;
        }

        $failed = $overview->failedQuery($this->option('locale'))->get();

        foreach ($failed as $request) {
            $this->reset($request);
        }

        $manager->dispatch($failed->all());
        $this->info($failed->count().' failed translation(s) queued again.');

        return self::SUCCESS;
    }

    public static function reset(TranslationRequest $request): void
    {
        $request->forceFill([
            'status' => TranslationRequest::PENDING,
            'attempts' => 0,
            'next_retry_at' => null,
            'error' => null,
            'error_category' => null,
            'lease_token' => null,
            'lease_expires_at' => null,
        ])->save();
    }
}
