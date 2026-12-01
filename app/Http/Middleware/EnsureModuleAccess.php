<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    /**
     * Allow the request only if the user's role is assigned one of the given modules.
     */
    public function handle(Request $request, Closure $next, string ...$moduleRoutes): Response
    {
        abort_unless($request->user()?->hasModule(...$moduleRoutes), 403);

        return $next($request);
    }
}
