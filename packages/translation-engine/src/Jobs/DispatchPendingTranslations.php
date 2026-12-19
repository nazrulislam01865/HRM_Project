<?php

namespace Itqan\TranslationEngine\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\TranslationManager;

/**
 * Safety net, run on a schedule: queues work that is due but has no job
 * (the server restarted, a job was lost, a wait is over, a worker died).
 */
class DispatchPendingTranslations implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(TranslationManager $manager): int
    {
        if (! $manager->enabled() || ! TranslationManager::ready()) {
            return 0;
        }

        // Fixed page wording changes only with a deploy: pick it up here.
        $manager->syncPageText();

        // English changed while translation was switched off: start that work now.
        $manager->dispatch($manager->queueOutdated());

        $now = now();

        $due = TranslationRequest::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', TranslationRequest::PENDING)
                    ->where(fn ($q) => $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', $now))
                    ->where('updated_at', '<=', $now->copy()->subMinutes(2)))
                ->orWhere(fn ($q) => $q->where('status', TranslationRequest::PROCESSING)->where('lease_expires_at', '<', $now)))
            ->orderBy('id')
            ->limit(200)
            ->get();

        $manager->dispatch($due->all());

        return $due->count();
    }
}
