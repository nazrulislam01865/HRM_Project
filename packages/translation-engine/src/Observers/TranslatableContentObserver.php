<?php

namespace Itqan\TranslationEngine\Observers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Itqan\TranslationEngine\TranslationManager;
use Throwable;

/**
 * Watches the content the site shows in English (home sections and items,
 * menus, site settings). After a save, only fields whose English really
 * changed get new translation work. A problem here never stops the save.
 */
class TranslatableContentObserver
{
    public bool $afterCommit = true;

    public function __construct(private readonly TranslationManager $manager) {}

    public function saved(Model $model): void
    {
        $this->safely(fn () => $this->manager->syncModel($model), $model);
    }

    public function deleted(Model $model): void
    {
        $this->safely(fn () => $this->manager->removeModel($model), $model);
    }

    private function safely(callable $work, Model $model): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            Log::error('Translation tracking failed for '.$model::class.' #'.$model->getKey().': '.$e->getMessage());

            if (app()->runningUnitTests()) {
                throw $e;
            }
        }
    }
}
