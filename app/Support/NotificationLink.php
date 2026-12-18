<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/** A notification only offers "Open" when the person it is for may actually open the page it points to. */
class NotificationLink
{
    public static function allows(User $user, ?string $url): bool
    {
        if (! $url) {
            return false;
        }
        try {
            $route = app('router')->getRoutes()->match(Request::create($url, 'GET'));
        } catch (\Throwable) {
            return true; // not one of our pages (or unknown): leave it to the page itself
        }
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:') && ! str_contains($middleware, ',')) {
                if (! $user->can(substr($middleware, 4))) {
                    return false;
                }
            }
        }

        return true;
    }
}
