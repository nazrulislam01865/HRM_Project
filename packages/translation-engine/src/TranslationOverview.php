<?php

namespace Itqan\TranslationEngine;

use Illuminate\Support\Facades\DB;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\TranslationMemory;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\Models\TranslationSuggestion;

/** Counts for the admin overview and `translation:status`. */
class TranslationOverview
{
    /** @return list<array<string,mixed>> one row per target language */
    public function perLanguage(): array
    {
        $active = TranslationSource::query()->where('active', true)->count();
        $rows = [];

        foreach (Language::query()->targets()->ordered()->get() as $language) {
            $code = $language->code;

            $current = DB::table('translation_sources as s')
                ->join('translations as t', fn ($j) => $j->on('t.source_id', '=', 's.id')->where('t.locale', '=', $code))
                ->where('s.active', true)
                ->whereColumn('t.source_hash', 's.source_hash')
                ->count();

            $withAny = DB::table('translation_sources as s')
                ->join('translations as t', fn ($j) => $j->on('t.source_id', '=', 's.id')->where('t.locale', '=', $code))
                ->where('s.active', true)
                ->count();

            $rows[] = [
                'language' => $language,
                'total' => $active,
                'current' => $current,
                'outdated' => $withAny - $current,
                'missing' => $active - $withAny,
                'pending' => TranslationSuggestion::query()->pending()->where('locale', $code)
                    ->whereHas('source', fn ($q) => $q->where('active', true))->count(),
                'queued' => TranslationRequest::query()->open()->where('locale', $code)->count(),
                'failed' => $this->failedQuery($code)->count(),
                'reused' => TranslationRequest::query()->where('locale', $code)
                    ->where('status', TranslationRequest::COMPLETED)
                    ->whereIn('result_origin', ['memory', 'history'])->count(),
            ];
        }

        return $rows;
    }

    /** Failed work for the English that is on the site now (older failures no longer matter). */
    public function failedQuery(?string $locale = null)
    {
        return TranslationRequest::query()
            ->where('status', TranslationRequest::FAILED)
            ->when($locale, fn ($q) => $q->where('locale', $locale))
            ->whereHas('source', fn ($q) => $q->where('active', true)->whereColumn('translation_sources.source_version', 'translation_requests.source_version'));
    }

    /** @return array<string,int> */
    public function memory(): array
    {
        return [
            'entries' => TranslationMemory::query()->count(),
            'reusable' => TranslationMemory::query()->where('reusable', true)->count(),
            'demo' => TranslationMemory::query()->where('provider', 'fake')->count(),
            'hits' => (int) TranslationMemory::query()->sum('hit_count'),
        ];
    }
}
