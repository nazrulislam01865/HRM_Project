<?php

namespace Itqan\TranslationEngine\Console;

use Illuminate\Console\Command;
use Itqan\ApiGateway\Models\ApiIntegration;
use Itqan\TranslationEngine\CostEstimator;
use Itqan\TranslationEngine\Models\Language;
use Itqan\TranslationEngine\TranslatorStatus;

/**
 * Rough size and cost of translating everything that is missing, before
 * anything is sent (API standard items 22 and 39). Changes nothing.
 */
class EstimateCommand extends Command
{
    protected $signature = 'translation:estimate {--locale= : Only this language, for example bn or zh-CN}';

    protected $description = 'Estimate tokens and cost of the missing translations (changes nothing, sends nothing)';

    public function handle(CostEstimator $estimator): int
    {
        $languages = Language::query()->targets()->where('auto_translate', true)
            ->when($this->option('locale'), fn ($q, $code) => $q->where('code', $code))
            ->ordered()->get();

        if ($languages->isEmpty()) {
            $this->error('No language to estimate. Check --locale or the "make new translations" switch in Admin > Translations.');

            return self::FAILURE;
        }

        $integration = ApiIntegration::for(TranslatorStatus::MAIN);
        $rows = [];
        $total = ['texts' => 0, 'calls' => 0, 'in' => 0, 'out' => 0];

        foreach ($languages as $language) {
            $estimate = $estimator->forLanguage($language);
            $rows[] = [$language->name.' ('.$language->code.')', number_format($estimate['texts']), number_format($estimate['calls']), number_format($estimate['input_tokens']), number_format($estimate['output_tokens']), $this->money($estimate['cost'])];
            $total = ['texts' => $total['texts'] + $estimate['texts'], 'calls' => $total['calls'] + $estimate['calls'], 'in' => $total['in'] + $estimate['input_tokens'], 'out' => $total['out'] + $estimate['output_tokens']];
        }

        $rows[] = ['Total', number_format($total['texts']), number_format($total['calls']), number_format($total['in']), number_format($total['out']), $this->money($estimator->cost($total['in'], $total['out']))];

        $this->table(['Language', 'Texts', 'Calls', 'Tokens sent (about)', 'Tokens back (about)', 'Cost (about)'], $rows);
        $this->line('Model: '.(config('translation.api.model') ?: 'not set').'. Already translated text and saved memory are not counted: they cost nothing. Short texts are sent '.max(1, (int) config('translation.cost.batch_size', 1)).' to a call.');
        $this->line('This is a rough guess. Models that "think" before answering can use more output tokens. Run a small batch first (translation:backfill --limit=10) and compare with Admin > Translations > Translator.');

        if (! $integration->hasPrices()) {
            $this->warn('Cost is not shown because the model prices are not set. Add them in Admin > Translations > Translator > Settings.');
        } elseif ($integration->monthly_budget_usd !== null) {
            $this->line('Monthly budget: $'.number_format((float) $integration->monthly_budget_usd, 2).' (spent so far this month: $'.number_format($integration->costThisMonth(), 4).').');
        }

        $this->line('Nothing was sent and nothing was changed.');

        return self::SUCCESS;
    }

    private function money(?float $cost): string
    {
        return $cost === null ? '–' : '$'.number_format($cost, $cost < 1 ? 4 : 2);
    }
}
