<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Itqan\TranslationEngine\Languages;
use Symfony\Component\HttpFoundation\Response;

/** Shows each request in the user's chosen language (saved on the user, or in the session before sign-in). */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->user()?->locale ?: $request->session()->get('locale');
        $languages = app(Languages::class);
        app()->setLocale($code && $languages->find($code) ? $code : Languages::source());

        return $next($request);
    }
}
