<?php

namespace Itqan\ApiGateway;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Itqan\ApiGateway\Console\PruneApiLogsCommand;

/**
 * Registers the API gateway in a Laravel project: its settings, tables,
 * alert email, and the daily clean-up of old call logs.
 */
class ApiGatewayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/integrations.php', 'integrations');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'api-gateway');

        $this->publishes([__DIR__.'/../config/integrations.php' => config_path('integrations.php')], 'api-gateway-config');
        $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'api-gateway-migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneApiLogsCommand::class]);

            // Call log rows older than 'log_days' are deleted every night.
            $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
                $schedule->command('api:prune-logs')->dailyAt('03:15')->withoutOverlapping();
            });
        }
    }
}
