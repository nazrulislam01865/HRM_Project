<?php

namespace Itqan\TranslationEngine\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationMemory;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\Models\TranslationRevision;
use Itqan\TranslationEngine\Models\TranslationSuggestion;
use Itqan\TranslationEngine\Providers\FakeTranslationProvider;

/**
 * Removes everything the demo translator made, so the real translator
 * starts clean. Real and hand-written translations are not touched.
 *
 * Demo text is found two ways: by its "fake" origin, and by the demo marker
 * ("[বাংলা ডেমো]", "[中文演示]") in the text itself, because demo text can
 * also have been reused from memory or restored from history.
 */
class ClearFakeCommand extends Command
{
    protected $signature = 'translation:clear-fake {--force : Do it without asking}';

    protected $description = 'Delete the demo ("fake") translations made while trying the workflow';

    public function handle(): int
    {
        $translations = Translation::query()->where(fn (Builder $q) => $this->fakeOr($q->where('origin', 'fake'), 'value'));
        $suggestions = TranslationSuggestion::query()->where(fn (Builder $q) => $this->fakeOr($q->where('origin', 'fake'), 'value'));
        $memory = TranslationMemory::query()->where(fn (Builder $q) => $this->fakeOr($q->where('provider', 'fake'), 'value'));
        $revisions = $this->fakeOr(TranslationRevision::query()->whereRaw('1 = 0'), 'value');

        // The finished work behind demo text: removed so backfill queues real work.
        $pairs = (clone $translations)->get(['source_id', 'locale']);
        $requests = TranslationRequest::query()
            ->whereNotIn('status', TranslationRequest::OPEN)
            ->where(function (Builder $q) use ($pairs): void {
                $q->where('result_origin', 'fake');

                foreach ($pairs as $pair) {
                    $q->orWhere(fn (Builder $p) => $p->where('source_id', $pair->source_id)->where('locale', $pair->locale));
                }
            });

        $this->line('Demo items: '.$translations->count().' published, '.$suggestions->count().' suggestions, '.$memory->count().' memory entries, '.$revisions->count().' history versions, '.$requests->count().' finished jobs.');

        if (! $this->option('force') && ! $this->confirm('Delete them? Real and hand-written translations are kept.')) {
            $this->line('Nothing deleted.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($translations, $suggestions, $memory, $revisions, $requests): void {
            $requests->delete();
            $translations->get()->each(fn (Translation $t) => $t->delete()); // their history goes with them
            $revisions->delete(); // demo versions left in the history of real translations
            $suggestions->delete();
            $memory->delete();
        });

        $this->info('Demo translations deleted. Run translation:backfill to queue the real ones.');

        return self::SUCCESS;
    }

    /** Adds "or the text contains a demo marker" to a query. */
    private function fakeOr(Builder $query, string $column): Builder
    {
        foreach (FakeTranslationProvider::markers() as $marker) {
            $query->orWhere($column, 'like', '%'.$marker.'%');
        }

        return $query;
    }
}
