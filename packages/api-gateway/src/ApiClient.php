<?php

namespace Itqan\ApiGateway;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Itqan\ApiGateway\Models\ApiCallLog;
use Itqan\ApiGateway\Models\ApiIntegration;
use Throwable;

/**
 * The one place the site calls outside APIs from (standard item 23).
 *
 * Every call goes through the same steps:
 * 1. Checks before calling: switched on, circuit breaker closed, budget left,
 *    key set, HTTPS to an allowed host. If not, nothing is sent (deferred).
 * 2. The call, with a connect and a total time limit.
 * 3. Temporary problems (time-out, network, rate limit, server error) are
 *    tried again up to 3 times, waiting 5, 15 and 45 seconds with a little
 *    random spread, or as long as the provider asks (Retry-After). The whole
 *    operation stops at its deadline. Wrong keys, refused requests and
 *    unusable answers are not tried again.
 * 4. The answer is checked by the caller's validator, not only the HTTP status.
 * 5. Every try is written to api_call_logs with one tracking ID, the time
 *    taken, tokens and cost. Keys and sent text are never logged.
 * 6. Repeated failures open the circuit breaker; serious problems email
 *    the owner (ApiAlerts).
 */
class ApiClient
{
    public function __construct(private readonly ApiAlerts $alerts) {}

    /**
     * @param array{
     *   operation: string,
     *   method: string,
     *   url: string,
     *   token: ?string,
     *   payload?: array<string,mixed>,
     *   body?: string,
     *   bearer?: bool,
     *   reference?: ?string,
     *   correlation_id?: ?string,
     *   guard?: bool,
     *   retry?: bool,
     *   validate?: callable(Response):mixed,
     *   usage?: callable(Response):array{model?:?string,input_tokens?:?int,cached_input_tokens?:?int,output_tokens?:?int},
     * } $call
     * @return array{data:mixed,response:Response,correlation_id:string,attempts:int,usage:array<string,mixed>}
     *
     * @throws ApiCallException
     */
    public function send(string $integrationKey, array $call): array
    {
        $integration = ApiIntegration::for($integrationKey);
        $settings = self::settings($integrationKey);
        $correlationId = $call['correlation_id'] ?? (string) Str::uuid();
        $token = (string) ($call['token'] ?? '');

        $this->guard($integration, $settings, $call, $token, $correlationId);

        $delays = ($call['retry'] ?? true) ? array_values($settings['retry_delays']) : [];
        $started = microtime(true);
        $attempt = 0;

        while (true) {
            $attempt++;
            $remaining = $settings['deadline'] - (microtime(true) - $started);
            $timeout = max(1, (int) min($settings['timeout'], floor($remaining)));
            $callStarted = microtime(true);
            $response = null;

            try {
                // Most APIs take the key as a Bearer header and a JSON body; some
                // (Google reCAPTCHA) take the key inside a form body instead.
                $request = ($call['bearer'] ?? true) ? Http::withToken($token) : Http::withOptions([]);
                $form = ($call['body'] ?? 'json') === 'form';
                if ($form) {
                    $request = $request->asForm();
                }
                $response = $request
                    ->acceptJson()
                    ->withHeaders(['X-Client-Request-Id' => $correlationId])
                    ->connectTimeout($settings['connect_timeout'])
                    ->timeout($timeout)
                    ->send($call['method'], $call['url'], isset($call['payload']) ? [$form ? 'form_params' : 'json' => $call['payload']] : []);

                $error = $response->successful() ? null : $this->fromResponse($response, $token);
            } catch (ConnectionException $e) {
                $error = $this->fromConnection($e, $token);
            } catch (Throwable $e) {
                $error = new ApiCallException('Unexpected error: '.self::clean($e->getMessage(), $token), ApiCallException::NETWORK, true);
            }

            $data = null;
            $usage = [];

            if ($error === null) {
                try {
                    $data = isset($call['validate']) ? ($call['validate'])($response) : $response->json();
                    $usage = isset($call['usage']) ? ($call['usage'])($response) : [];
                } catch (ApiCallException $e) {
                    $error = $e;
                } catch (Throwable $e) {
                    $error = new ApiCallException('The answer could not be read: '.self::clean($e->getMessage(), $token), ApiCallException::INVALID_RESPONSE);
                }
            }

            $duration = (int) round((microtime(true) - $callStarted) * 1000);

            if ($error === null) {
                $this->log($integration, $call, $correlationId, $attempt, ApiCallLog::SUCCESS, $response?->status(), null, $duration, $usage);
                $this->recordSuccess($integration);

                return ['data' => $data, 'response' => $response, 'correlation_id' => $correlationId, 'attempts' => $attempt, 'usage' => $usage];
            }

            // Tokens of an unusable answer were still paid for, so they are logged too.
            if ($error->category === ApiCallException::INVALID_RESPONSE && $response !== null && isset($call['usage'])) {
                try {
                    $usage = ($call['usage'])($response);
                } catch (Throwable) {
                    $usage = [];
                }
            }

            $wait = $this->nextWait($error, $attempt, $delays, $settings);
            $elapsed = microtime(true) - $started;

            if ($wait !== null && $elapsed + $wait + 1 >= $settings['deadline']) {
                $wait = null;
                $error = new ApiCallException($error->getMessage().' Stopped: the '.$settings['deadline'].'-second limit for the whole operation was reached.', $error->category, $error->temporary, $error->retryAfterSeconds, $error->httpStatus);
            }

            if ($wait !== null) {
                $this->log($integration, $call, $correlationId, $attempt, ApiCallLog::RETRYING, $error->httpStatus, $error, $duration, $usage);
                Sleep::for((int) round($wait * 1000))->milliseconds();

                continue;
            }

            $this->log($integration, $call, $correlationId, $attempt, ApiCallLog::FAILED, $error->httpStatus, $error, $duration, $usage);
            $this->recordFailure($integration, $error, $settings);

            throw $error->withCall($correlationId, $attempt);
        }
    }

    /** False until the API tables exist (e.g. during a deploy before migrate). */
    public static function ready(): bool
    {
        try {
            return Schema::hasTable('api_integrations')
                && Schema::hasTable('api_call_logs');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Settings for one API: the defaults with its own overrides.
     *
     * @return array<string,mixed>
     */
    public static function settings(string $integrationKey): array
    {
        return array_merge(
            (array) config('integrations.defaults', []),
            (array) config('integrations.integrations.'.$integrationKey, [])
        );
    }

    /** Removes anything that looks like a key from text before it is saved or shown. */
    public static function clean(string $text, ?string $token = null): string
    {
        if ($token !== null && $token !== '') {
            $text = str_replace($token, '[key hidden]', $text);
        }

        $text = (string) preg_replace('/\bsk-[A-Za-z0-9_\-]{6,}/', 'sk-[hidden]', $text);
        $text = (string) preg_replace('/Bearer\s+\S+/i', 'Bearer [hidden]', $text);

        return Str::limit(trim(preg_replace('/\s+/', ' ', $text) ?? ''), 480);
    }

    /** Stops before anything is sent when the call must not or cannot be made. */
    private function guard(ApiIntegration $integration, array $settings, array $call, string $token, string $correlationId): void
    {
        $url = (string) $call['url'];
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $allowed = array_map('strtolower', (array) ($settings['allowed_hosts'] ?? []));

        if (! str_starts_with(strtolower($url), 'https://') || ($allowed !== [] && ! in_array($host, $allowed, true))) {
            $error = new ApiCallException('The address '.$host.' is not an allowed HTTPS address for this API, so the key was not sent.', ApiCallException::INSECURE, correlationId: $correlationId);
            $this->noteProblem($integration, $error);
            $this->alerts->notify($integration, $error);

            throw $error;
        }

        if ($token === '') {
            $error = new ApiCallException('No API key is set in .env.', ApiCallException::NOT_CONFIGURED, deferred: true, retryAfterSeconds: 3600, correlationId: $correlationId);
            $this->noteProblem($integration, $error);
            $this->alerts->notify($integration, $error);

            throw $error;
        }

        if (! ($call['guard'] ?? true)) {
            return;
        }

        if (! $integration->enabled) {
            throw new ApiCallException('Switched off in the admin panel.', ApiCallException::PAUSED, deferred: true, retryAfterSeconds: 900, correlationId: $correlationId);
        }

        if ($integration->circuitOpen()) {
            throw new ApiCallException(
                'Paused until '.$integration->circuit_open_until->format('H:i').' after '.$settings['circuit_failures'].' failed calls in a row.',
                ApiCallException::CIRCUIT_OPEN,
                deferred: true,
                retryAfterSeconds: max(60, (int) now()->diffInSeconds($integration->circuit_open_until, true)),
                correlationId: $correlationId,
            );
        }

        if ($integration->budgetReached()) {
            $error = new ApiCallException(
                'This month\'s budget of $'.number_format((float) $integration->monthly_budget_usd, 2).' is used up. Raise it in Admin > Translations > Translator, or wait for next month.',
                ApiCallException::BUDGET,
                deferred: true,
                retryAfterSeconds: 3600,
                correlationId: $correlationId,
            );
            $this->alerts->notify($integration, $error);

            throw $error;
        }
    }

    /** Seconds to wait before the next try, or null when there is no next try. */
    private function nextWait(ApiCallException $error, int $attempt, array $delays, array $settings): ?float
    {
        if (! $error->temporary || $attempt > count($delays)) {
            return null;
        }

        if ($error->retryAfterSeconds !== null) {
            // A long wait is not done inside the job; the work is kept and tried later.
            return $error->retryAfterSeconds > $settings['max_retry_after'] ? null : (float) $error->retryAfterSeconds;
        }

        $base = (float) $delays[$attempt - 1];
        $spread = (float) $settings['jitter'];

        return max(0.5, $base * (1 + (mt_rand() / mt_getrandmax() * 2 - 1) * $spread));
    }

    private function fromResponse(Response $response, string $token): ApiCallException
    {
        $status = $response->status();
        $body = $response->json();
        $message = is_array($body) ? (string) data_get($body, 'error.message', '') : '';
        $code = is_array($body) ? (string) (data_get($body, 'error.code') ?? data_get($body, 'error.type') ?? '') : '';
        $message = self::clean($message !== '' ? $message : Str::limit((string) $response->body(), 200), $token);
        $retryAfter = $this->retryAfter($response);

        return match (true) {
            $status === 429 && in_array($code, ['insufficient_quota', 'billing_hard_limit_reached'], true) => new ApiCallException('No credit or quota left: '.$message, ApiCallException::QUOTA, false, null, $status),
            $status === 429 => new ApiCallException('Rate limit: '.$message, ApiCallException::RATE_LIMITED, true, $retryAfter, $status),
            $status === 408 => new ApiCallException('Time-out: '.$message, ApiCallException::TIMEOUT, true, $retryAfter, $status),
            $status >= 500 => new ApiCallException('Service error '.$status.': '.$message, ApiCallException::SERVER_ERROR, true, $retryAfter, $status),
            $status === 401 => new ApiCallException('The API key was not accepted: '.$message, ApiCallException::AUTH, false, null, $status),
            $status === 403 => new ApiCallException('Not allowed: '.$message, ApiCallException::PERMISSION, false, null, $status),
            $status === 404 => new ApiCallException('Not found (check the model name): '.$message, ApiCallException::NOT_FOUND, false, null, $status),
            default => new ApiCallException('Request refused ('.$status.'): '.$message, ApiCallException::BAD_REQUEST, false, null, $status),
        };
    }

    private function fromConnection(ConnectionException $e, string $token): ApiCallException
    {
        $message = self::clean($e->getMessage(), $token);
        $timedOut = str_contains(strtolower($message), 'timed out') || str_contains($message, 'cURL error 28');

        return $timedOut
            ? new ApiCallException('No answer in time: '.$message, ApiCallException::TIMEOUT, true)
            : new ApiCallException('Could not connect: '.$message, ApiCallException::NETWORK, true);
    }

    private function retryAfter(Response $response): ?int
    {
        $header = trim((string) $response->header('Retry-After'));

        if ($header === '') {
            return null;
        }

        if (is_numeric($header)) {
            return max(0, (int) ceil((float) $header));
        }

        $time = strtotime($header);

        return $time ? max(0, $time - time()) : null;
    }

    /** @param array<string,mixed> $usage */
    private function log(ApiIntegration $integration, array $call, string $correlationId, int $attempt, string $outcome, ?int $httpStatus, ?ApiCallException $error, int $duration, array $usage): void
    {
        $input = isset($usage['input_tokens']) ? (int) $usage['input_tokens'] : null;
        $output = isset($usage['output_tokens']) ? (int) $usage['output_tokens'] : null;
        $cached = isset($usage['cached_input_tokens']) ? min((int) $usage['cached_input_tokens'], $input ?? 0) : null;
        $cost = null;

        if ($integration->hasPrices() && ($input !== null || $output !== null)) {
            // Cached input tokens (prompt caching) are billed at their own lower price when one is set.
            $cachedPrice = $integration->cached_input_price_per_million !== null
                ? (float) $integration->cached_input_price_per_million
                : (float) $integration->input_price_per_million;

            $cost = ((($input ?? 0) - ($cached ?? 0)) * (float) $integration->input_price_per_million
                + ($cached ?? 0) * $cachedPrice
                + ($output ?? 0) * (float) $integration->output_price_per_million) / 1_000_000;
        }

        try {
            ApiCallLog::query()->create([
                'integration_key' => $integration->key,
                'operation' => $call['operation'],
                'correlation_id' => $correlationId,
                'attempt' => $attempt,
                'outcome' => $outcome,
                'http_status' => $httpStatus,
                'error_category' => $error?->category,
                'error_message' => $error ? Str::limit($error->getMessage(), 480) : null,
                'duration_ms' => $duration,
                'model' => isset($usage['model']) ? Str::limit((string) $usage['model'], 120, '') : null,
                'input_tokens' => $input,
                'cached_input_tokens' => $cached,
                'output_tokens' => $output,
                'cost_usd' => $cost,
                'reference' => isset($call['reference']) ? Str::limit((string) $call['reference'], 120, '') : null,
            ]);
        } catch (Throwable $e) {
            // A full disk or a missing table must not hide the real result.
            Log::warning('API call log could not be written: '.$e::class);
        }
    }

    /** A call refused before sending still shows as the last failure, so the state is honest. */
    private function noteProblem(ApiIntegration $integration, ApiCallException $error): void
    {
        ApiIntegration::query()->whereKey($integration->id)->update([
            'last_failure_at' => now(),
            'last_error' => Str::limit($error->getMessage(), 480),
            'updated_at' => now(),
        ]);
    }

    private function recordSuccess(ApiIntegration $integration): void
    {
        ApiIntegration::query()->whereKey($integration->id)->update([
            'consecutive_failures' => 0,
            'circuit_open_until' => null,
            'last_success_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function recordFailure(ApiIntegration $integration, ApiCallException $error, array $settings): void
    {
        $update = ['last_failure_at' => now(), 'last_error' => Str::limit($error->getMessage(), 480), 'updated_at' => now()];

        // One bad text says nothing about the service; everything else counts towards the breaker.
        $counts = ! in_array($error->category, [ApiCallException::INVALID_RESPONSE, ApiCallException::BAD_REQUEST], true);

        if ($counts) {
            ApiIntegration::query()->whereKey($integration->id)->increment('consecutive_failures', 1, $update);
        } else {
            ApiIntegration::query()->whereKey($integration->id)->update($update);
        }

        $integration->refresh();

        if ($counts && $integration->consecutive_failures >= (int) $settings['circuit_failures'] && ! $integration->circuitOpen()) {
            $integration->forceFill(['circuit_open_until' => now()->addSeconds((int) $settings['circuit_cooldown'])])->save();

            $this->alerts->notify($integration, new ApiCallException(
                $integration->consecutive_failures.' calls failed in a row, so calls are paused for '.(int) ceil($settings['circuit_cooldown'] / 60).' minutes. Last error: '.$error->getMessage(),
                ApiCallException::CIRCUIT_OPEN,
            ));
        }

        if ($error->critical()) {
            $this->alerts->notify($integration, $error);
        }
    }
}
