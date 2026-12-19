<?php

namespace Itqan\TranslationEngine\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Itqan\TranslationEngine\TranslationWorker;

/**
 * Runs one translation request. Safe to run twice: the request is claimed
 * first, so a second copy of the job does nothing.
 */
class GenerateTranslation implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    // Retries are handled by the request itself (with waits), not by the queue.
    public int $tries = 1;

    // Longer than the API deadline (config/integrations.php), so a call with its retries can finish.
    public int $timeout = 210;

    public function __construct(public readonly int $requestId) {}

    public function handle(TranslationWorker $worker): void
    {
        $worker->process($this->requestId);
    }
}
