<?php

namespace Itqan\TranslationEngine;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Itqan\TranslationEngine\Jobs\DispatchPendingTranslations;
use Itqan\TranslationEngine\Observers\TranslatableContentObserver;
use Throwable;

/**
 * Plugs the translation engine into a Laravel project. Everything about the
 * project comes from its config/translation.php: what to translate (models,
 * source providers, page text), the admin's address and access, and costs.
 */
class TranslationEngineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/translation.php', 'translation');

        // The translators' API gateway settings; the project's own entries win.
        if (! $this->app->configurationIsCached()) {
            $config = $this->app['config'];
            $engine = require __DIR__.'/../config/integrations-translation.php';

            foreach ($engine as $key => $settings) {
                $config->set('integrations.integrations.'.$key, array_merge($settings, (array) $config->get('integrations.integrations.'.$key, [])));
            }
        }

        // Read once per request or queued job, so a change made elsewhere is seen by the next one.
        $this->app->scoped(Languages::class);
        $this->app->scoped(TranslationRegistry::class);
        $this->app->singleton(LanguageCatalogue::class);
        // One per request: the translations of a page are read in one query.
        $this->app->scoped(TranslationResolver::class);
        // One per request: the source text changed while saving, for the "what happened to the translations" note.
        $this->app->scoped(TranslationChangeLog::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'translation-engine');

        $this->publishes([__DIR__.'/../config/translation.php' => config_path('translation.php')], 'translation-engine-config');
        $this->publishes([__DIR__.'/../resources/catalogue/languages.php' => config_path('translation-languages.php')], 'translation-engine-catalogue');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/translation-engine')], 'translation-engine-views');
        $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'translation-engine-migrations');

        $this->registerAdminRoutes();
        $this->registerPageTextDirective();

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\AuditCommand::class,
                Console\BackfillCommand::class,
                Console\ClearFakeCommand::class,
                Console\EstimateCommand::class,
                Console\RetryFailedCommand::class,
                Console\SharedMemoryCommand::class,
                Console\StatusCommand::class,
                Console\TestConnectionCommand::class,
            ]);

            // Safety net: queues work that is due but has no job (e.g. after a restart).
            $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
                $schedule->job(new DispatchPendingTranslations)->everyFiveMinutes()->withoutOverlapping();
            });
        }

        // Translator choices made in the admin win over .env. A long-running queue
        // worker reads them again before each job, so a change applies without a restart.
        TranslatorSettings::apply();
        Queue::before(static fn () => TranslatorSettings::apply());

        $this->observeSources();
    }

    private function registerAdminRoutes(): void
    {
        if (! config('translation.admin.enabled', true) || $this->app->routesAreCached()) {
            return;
        }

        Route::middleware((array) config('translation.admin.middleware', ['web', 'auth']))
            ->prefix(trim((string) config('translation.admin.prefix', 'admin/translations'), '/'))
            ->name('translation-engine.')
            ->group(__DIR__.'/../routes/admin.php');
    }

    /** @ui('group.name'): fixed page wording in the page's language, escaped. */
    private function registerPageTextDirective(): void
    {
        $directive = config('translation.page_text.directive');

        if (is_string($directive) && $directive !== '') {
            Blade::directive($directive, fn (string $key) => '<?php echo e(app(\\'.TranslationResolver::class.'::class)->pageText('.$key.')); ?>');
        }
    }

    /** Source edits are tracked for translation: every model a source provider describes is watched. */
    private function observeSources(): void
    {
        try {
            $types = $this->app->make(TranslationRegistry::class)->types();
        } catch (Throwable $e) {
            // A wrong class in config/translation.php must not take the whole project down.
            report($e);

            return;
        }

        foreach (array_unique($types) as $class) {
            $class::observe(TranslatableContentObserver::class);
        }
    }
}
