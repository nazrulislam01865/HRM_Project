<?php

namespace Itqan\TranslationEngine;

use Illuminate\Support\Collection;
use Itqan\ApiGateway\ApiClient;
use Itqan\ApiGateway\Models\ApiCallLog;
use Itqan\ApiGateway\Models\ApiIntegration;
use Itqan\TranslationEngine\Models\TranslationRequest;
use Throwable;

/**
 * What the admin sees about the translator API: its state, health, usage
 * and the notice board of problems (API standard items 6, 12, 22).
 */
class TranslatorStatus
{
    /** API gateway keys of the main and the backup translator. */
    public const MAIN = 'openai_translation';

    public const FALLBACK = 'translation_fallback';

    public const OPERATIONAL = 'operational';

    public const DEGRADED = 'degraded';

    public const PAUSED = 'paused';

    public const UNAVAILABLE = 'unavailable';

    public const NOT_CONFIGURED = 'not_configured';

    public const DEMO = 'demo';

    public const LABELS = [
        self::OPERATIONAL => 'Operational',
        self::DEGRADED => 'Degraded',
        self::PAUSED => 'Paused',
        self::UNAVAILABLE => 'Unavailable',
        self::NOT_CONFIGURED => 'Not configured',
        self::DEMO => 'Demo translator',
    ];

    public static function ready(): bool
    {
        try {
            return ApiClient::ready();
        } catch (Throwable) {
            return false;
        }
    }

    public function integration(): ApiIntegration
    {
        return ApiIntegration::for(TranslatorStatus::MAIN);
    }

    /** @return array<string,mixed> */
    public function health(ApiIntegration $integration): array
    {
        $logs = ApiCallLog::query()->where('integration_key', $integration->key);

        $day = (clone $logs)->where('created_at', '>=', now()->subDay())->where('operation', 'translate');
        $finished = (clone $day)->whereIn('outcome', [ApiCallLog::SUCCESS, ApiCallLog::FAILED]);
        $calls = (clone $finished)->count();
        $ok = (clone $day)->where('outcome', ApiCallLog::SUCCESS)->count();

        $month = (clone $logs)->where('created_at', '>=', now()->startOfMonth());

        return [
            'calls_24h' => $calls,
            'success_rate' => $calls > 0 ? (int) round($ok / $calls * 100) : null,
            'retries_24h' => (clone $day)->where('outcome', ApiCallLog::RETRYING)->count(),
            'average_ms' => (int) round((float) (clone $day)->where('outcome', ApiCallLog::SUCCESS)->avg('duration_ms')),
            'month_calls' => (clone $month)->where('operation', 'translate')->whereIn('outcome', [ApiCallLog::SUCCESS, ApiCallLog::FAILED])->count(),
            'month_input_tokens' => (int) (clone $month)->sum('input_tokens'),
            'month_output_tokens' => (int) (clone $month)->sum('output_tokens'),
            'month_cost' => (float) (clone $month)->sum('cost_usd'),
            'budget' => $integration->monthly_budget_usd !== null ? (float) $integration->monthly_budget_usd : null,
        ];
    }

    /** One word for the state of the translator. */
    public function state(ApiIntegration $integration, ?array $health = null): string
    {
        if (config('translation.driver') === 'fake') {
            return self::DEMO;
        }

        if (config('translation.driver') !== 'openai' || (string) config('translation.api.key') === '' || (string) config('translation.api.model') === '') {
            return self::NOT_CONFIGURED;
        }

        if (! $integration->enabled || $integration->budgetReached()) {
            return self::PAUSED;
        }

        if ($integration->circuitOpen()) {
            return self::UNAVAILABLE;
        }

        $health ??= $this->health($integration);

        $lastFailureIsNewer = $integration->last_failure_at !== null
            && $integration->last_failure_at->gt(now()->subDay())
            && ($integration->last_success_at === null || $integration->last_failure_at->gt($integration->last_success_at));

        if ($integration->consecutive_failures > 0 || $lastFailureIsNewer || ($health['calls_24h'] >= 5 && ($health['success_rate'] ?? 100) < 90)) {
            return self::DEGRADED;
        }

        return self::OPERATIONAL;
    }

    /**
     * The notice board: problems that need an admin, most serious first.
     *
     * @return list<array{level:string,title:string,text:string}>
     */
    public function notices(ApiIntegration $integration): array
    {
        $notices = [];
        $driver = (string) config('translation.driver');
        $real = $driver === 'openai';

        if ($real && (string) config('translation.api.key') === '') {
            $notices[] = ['level' => 'critical', 'title' => 'No API key', 'text' => 'No API key is set (add it below under Service, model and key), so nothing can be translated. Work waits until it is set.'];
        }

        if ($real && (string) config('translation.api.model') === '') {
            $notices[] = ['level' => 'critical', 'title' => 'No model', 'text' => 'No model is chosen. Enter it below under Service, model and key.'];
        }

        $url = (string) config('translation.api.url');
        $allowed = (array) (ApiClient::settings($integration->key)['allowed_hosts'] ?? []);

        if ($real && (! str_starts_with(strtolower($url), 'https://') || ($allowed !== [] && ! in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), $allowed, true)))) {
            $notices[] = ['level' => 'critical', 'title' => 'Unsafe address', 'text' => 'TRANSLATION_API_URL must be https:// on '.implode(' or ', $allowed).'. The key is not sent anywhere else.'];
        }

        if (! in_array($driver, ['openai', 'fake'], true)) {
            $notices[] = ['level' => 'critical', 'title' => 'Unknown translator', 'text' => 'TRANSLATION_DRIVER is "'.$driver.'". Use openai or fake.'];
        }

        if ($real && $integration->circuitOpen()) {
            $notices[] = ['level' => 'critical', 'title' => 'Paused after repeated failures', 'text' => 'Calls stopped until '.$integration->circuit_open_until->format('d M, H:i').'. Last error: '.($integration->last_error ?: 'not recorded').' Press "Resume now" after fixing the cause.'];
        }

        if ($real && $integration->budgetReached()) {
            $notices[] = ['level' => 'critical', 'title' => 'Monthly budget used up', 'text' => 'This month\'s cost has reached $'.number_format((float) $integration->monthly_budget_usd, 2).'. Work waits until next month or until the budget is raised below.'];
        }

        if (! $integration->enabled) {
            $notices[] = ['level' => 'warning', 'title' => 'Switched off', 'text' => 'The translator is switched off here. Work waits and starts again when it is switched back on.'];
        }

        if ($real && ! $integration->hasPrices()) {
            $notices[] = ['level' => 'warning', 'title' => 'Prices not set', 'text' => 'Tokens are counted, but cost and the budget limit need the model\'s prices per million tokens (Settings below).'];
        }

        if ($real && trim((string) $integration->alert_email) === '') {
            $notices[] = ['level' => 'warning', 'title' => 'No alert email', 'text' => 'Serious problems are only shown here and in the website log. Add an alert email below.'];
        }

        if ($real && trim((string) $integration->owner_name) === '') {
            $notices[] = ['level' => 'warning', 'title' => 'No owner', 'text' => 'Name the person responsible for this API (Settings below).'];
        }

        return $notices;
    }

    /** Work that failed after its automatic retries: needs an admin. */
    public function failedQuery()
    {
        return TranslationRequest::query()
            ->where('status', TranslationRequest::FAILED)
            ->whereHas('source', fn ($q) => $q->where('active', true))
            ->with('source')
            ->latest('updated_at');
    }

    /** Work that is waiting (switched off, paused, over budget, rate limited) and will run by itself. */
    public function waitingCount(): int
    {
        return TranslationRequest::query()
            ->where('status', TranslationRequest::PENDING)
            ->whereNotNull('error_category')
            ->count();
    }

    /** @return array{critical:int,failed:int} counts for badges and the dashboard */
    public function counts(): array
    {
        if (! self::ready()) {
            return ['critical' => 0, 'failed' => 0];
        }

        $notices = collect($this->notices($this->integration()));

        return [
            'critical' => $notices->where('level', 'critical')->count(),
            'failed' => $this->failedQuery()->count(),
        ];
    }

    /** @return Collection<int,ApiCallLog> */
    public function recentCalls(ApiIntegration $integration, int $limit = 25): Collection
    {
        return ApiCallLog::query()->where('integration_key', $integration->key)->latest('id')->limit($limit)->get();
    }
}
