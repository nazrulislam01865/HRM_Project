<?php

namespace Itqan\TranslationEngine\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Itqan\TranslationEngine\ChangeReport;
use Itqan\TranslationEngine\TranslationChangeLog;
use Itqan\TranslationEngine\TranslationManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * After an admin saves English anywhere (a home section, a menu, an insight…),
 * the message on the next page also says what happened to each language:
 * up to date, waiting for review (with a link), still being made, or failed.
 * Languages still being made show a spinner and update by themselves (see
 * admin/translations/partials/live and ChangeReport).
 */
class ReportTranslationChanges
{
    public function handle(Request $request, Closure $next): Response
    {
        app(TranslationChangeLog::class)->clear();
        $response = $next($request);

        if (! $response instanceof RedirectResponse || $request->routeIs('translation-engine.*') || ! TranslationManager::ready()) {
            return $response;
        }

        $ids = app(TranslationChangeLog::class)->ids();
        if ($ids === []) {
            return $response;
        }

        try {
            $request->session()->flash('translation_notice', app(ChangeReport::class)->summary($ids));
        } catch (\Throwable $e) {
            report($e); // A missing note must never stop the save itself.
        }

        return $response;
    }
}
