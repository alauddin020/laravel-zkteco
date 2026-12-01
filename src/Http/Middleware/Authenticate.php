<?php

namespace Alal\Zkteco\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * Like Laravel's "auth" middleware, but safe for apps without a login page.
 *
 *   zkteco.auth            default guard
 *   zkteco.auth:sanctum    first configured guard of the list (missing guards
 *                          are skipped, so the default config works without Sanctum)
 *
 * Guests get a redirect to the "login" route when the app has one and the
 * request is a browser request; otherwise 401 Unauthenticated (JSON for API
 * requests). Laravel's own middleware throws "Route [login] not defined".
 */
class Authenticate
{
    public function handle(Request $request, Closure $next, ...$guards)
    {
        $configured = array_keys((array) config('auth.guards', []));
        $guards = array_values(array_filter($guards, fn ($g) => in_array($g, $configured, true)));

        foreach ($guards ?: [null] as $guard) {
            if (Auth::guard($guard)->check()) {
                Auth::shouldUse($guard ?: Auth::getDefaultDriver());

                return $next($request);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (Route::has('login')) {
            return redirect()->guest(route('login'));
        }

        abort(401, 'Unauthenticated.');
    }
}
