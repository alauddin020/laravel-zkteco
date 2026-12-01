<?php

namespace Alal\Zkteco\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** API routes always answer JSON (401, 403, 404 and 422 included). */
class ForceJson
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
