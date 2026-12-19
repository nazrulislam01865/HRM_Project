<?php

namespace Itqan\TranslationEngine\Console;

use Illuminate\Console\Command;
use Itqan\TranslationEngine\SharedMemory;
use Throwable;

/** Shows the state of the shared translation memory, and makes its table. */
class SharedMemoryCommand extends Command
{
    protected $signature = 'translation:shared-memory {--install : Make the shared table on the shared connection if it is missing}';

    protected $description = 'Show or set up the translation memory shared between projects of the same client';

    public function handle(SharedMemory $shared): int
    {
        if (! config('translation.memory.shared.enabled')) {
            $this->line('Shared memory is off (TRANSLATION_SHARED_MEMORY=false). This project uses only its own memory.');

            return self::SUCCESS;
        }

        if ($shared->scope() === '') {
            $this->error('Set TRANSLATION_SHARED_MEMORY_SCOPE to the same name in every project that should share.');

            return self::FAILURE;
        }

        if ($this->option('install')) {
            try {
                $this->info($shared->install() ? 'The shared table was made.' : 'The shared table is there already.');
            } catch (Throwable $e) {
                $this->error('The shared table could not be made: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        $counts = $shared->counts();

        if ($counts === null) {
            $this->error('The shared memory cannot be read. Check TRANSLATION_SHARED_MEMORY_CONNECTION, then run this with --install.');

            return self::FAILURE;
        }

        $this->line('Shared memory is on, scope "'.$shared->scope().'": '.$counts['entries'].' entries, '.$counts['reusable'].' offered for reuse.');

        return self::SUCCESS;
    }
}
