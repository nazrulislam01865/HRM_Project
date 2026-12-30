<?php

use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;

/** What the app answers when a form arrives with an out-of-date CSRF token (tests skip the check itself). */
function expiredPost(string $path, string $origin)
{
    $request = Request::create('http://localhost'.$path, 'POST', server: ['HTTP_ORIGIN' => $origin]);
    $request->setLaravelSession(app('session.store'));
    app()->instance('request', $request);

    return app(ExceptionHandler::class)->render($request, new TokenMismatchException);
}

test('signing out from an out-of-date page still signs out', function () {
    $this->actingAs(User::factory()->create());

    $response = expiredPost('/logout', 'http://localhost');

    expect($response->getStatusCode())->toBe(302)->and($response->headers->get('Location'))->toBe(route('login'))
        ->and(Auth::check())->toBeFalse();
});

test('another site cannot sign a person out, and other expired forms just reload', function () {
    $this->actingAs(User::factory()->create());

    expect(expiredPost('/logout', 'http://evil.test')->getStatusCode())->toBe(302)->and(Auth::check())->toBeTrue()
        ->and(expiredPost('/locale', 'http://localhost')->getStatusCode())->toBe(302)->and(Auth::check())->toBeTrue();
});
