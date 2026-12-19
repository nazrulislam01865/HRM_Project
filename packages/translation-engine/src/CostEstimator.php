<?php

namespace Itqan\TranslationEngine;

use Itqan\ApiGateway\Models\ApiIntegration;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\Models\Translation;
use Itqan\TranslationEngine\Models\TranslationSource;
use Itqan\TranslationEngine\Support\Scripts;

/**
 * A rough cost of translating what is still missing in a language, before
 * anything is sent: texts already translated or in memory cost nothing, and
 * short texts are counted in batches as the worker sends them.
 */
class CostEstimator
{
    /** Tokens of the fixed instructions and glossary sent with every call. */
    private const TOKENS_PER_CALL = 450;

    public function __construct(private readonly TranslationMemoryService $memory) {}

    /**
     * @return array{texts:int,calls:int,input_tokens:int,output_tokens:int,cost:?float}
     */
    public function forLanguage(Language $language): array
    {
        $texts = 0;
        $characters = 0;

        TranslationSource::query()->where('active', true)->chunkById(200, function ($sources) use ($language, &$texts, &$characters): void {
            foreach ($sources as $source) {
                $current = Translation::query()->where('source_id', $source->id)->where('locale', $language->code)
                    ->where('source_hash', $source->source_hash)->where('origin', '!=', 'fake')->exists();

                if ($current || $this->memory->find($this->memory->key($source, $language->code))) {
                    continue;
                }

                $texts++;
                $characters += mb_strlen($source->source_text);
            }
        });

        $batch = max(1, (int) config('translation.cost.batch_size', 1));
        $perBatch = max(500, (int) config('translation.cost.batch_characters', 4000));
        $calls = $texts === 0 ? 0 : max((int) ceil($texts / $batch), (int) ceil($characters / $perBatch));
        $input = $calls * self::TOKENS_PER_CALL + (int) ceil($characters / 4) + $texts * 15;
        $output = (int) ceil($characters / 4 * Scripts::tokenRatio($language->script)) + $texts * 12;

        return ['texts' => $texts, 'calls' => $calls, 'input_tokens' => $input, 'output_tokens' => $output, 'cost' => $this->cost($input, $output)];
    }

    public function cost(int $input, int $output): ?float
    {
        $integration = ApiIntegration::for(TranslatorStatus::MAIN);

        if (! $integration->hasPrices()) {
            return null;
        }

        return ($input * (float) $integration->input_price_per_million + $output * (float) $integration->output_price_per_million) / 1_000_000;
    }
}
