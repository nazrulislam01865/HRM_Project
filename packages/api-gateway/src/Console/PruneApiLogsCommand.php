<?php

namespace Itqan\ApiGateway\Console;

use Illuminate\Console\Command;
use Itqan\ApiGateway\ApiClient;
use Itqan\ApiGateway\Models\ApiCallLog;

/**
 * Deletes old API call log rows (API standard item 44: keep data only as
 * long as needed). Runs daily from routes/console.php.
 */
class PruneApiLogsCommand extends Command
{
    protected $signature = 'api:prune-logs {--days= : Keep this many days (default from config/integrations.php)}';

    protected $description = 'Delete API call log rows older than the kept period';

    public function handle(): int
    {
        if (! ApiClient::ready()) {
            return self::SUCCESS;
        }

        $days = max(7, (int) ($this->option('days') ?? config('integrations.defaults.log_days', 90)));
        $deleted = ApiCallLog::query()->where('created_at', '<', now()->subDays($days))->delete();

        $this->info($deleted.' API log rows older than '.$days.' days deleted.');

        return self::SUCCESS;
    }
}
