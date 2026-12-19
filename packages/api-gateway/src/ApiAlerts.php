<?php

namespace Itqan\ApiGateway;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Itqan\ApiGateway\Mail\ApiFailureAlert;
use Itqan\ApiGateway\Models\ApiIntegration;
use Throwable;

/**
 * Tells people about serious API problems (standard item 13).
 * Always written to the Laravel log; emailed to the API's alert address at
 * most once an hour per kind of problem. A failing email never breaks the site.
 */
class ApiAlerts
{
    public function notify(ApiIntegration $integration, ApiCallException $error): void
    {
        Log::error('[API] '.$integration->name.' · '.ApiCallException::label($error->category).': '.$error->getMessage());

        $email = trim((string) $integration->alert_email);

        // An API that is itself the site's mail transport (its 'mailer' setting names the
        // mailer) is only logged while mail goes through it: an alert would loop.
        $mailer = ApiClient::settings($integration->key)['mailer'] ?? null;

        if ($mailer !== null && config('mail.default') === $mailer) {
            return;
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $minutes = (int) (ApiClient::settings($integration->key)['alert_every_minutes'] ?? 60);

        try {
            if (! Cache::add('api-alert:'.$integration->key.':'.$error->category, now()->timestamp, now()->addMinutes(max(1, $minutes)))) {
                return;
            }

            Mail::to($email)->send(new ApiFailureAlert($integration->name, $error->category, $error->getMessage(), $error->correlationId, $this->adminUrl($integration)));
        } catch (Throwable $e) {
            Log::error('[API] The alert email for '.$integration->name.' could not be sent: '.$e::class);
        }
    }

    /** The admin page for this API, from its 'admin_route' setting (a route name). */
    private function adminUrl(ApiIntegration $integration): ?string
    {
        $route = ApiClient::settings($integration->key)['admin_route'] ?? null;

        return is_string($route) && Route::has($route) ? route($route) : null;
    }
}
