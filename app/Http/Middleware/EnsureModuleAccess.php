<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    /**
     * Allow the request only if the user's role is assigned the given module.
     */
    public function handle(Request $request, Closure $next, string $moduleRoute): Response
    {
        $role = $request->user()?->role;

        abort_unless($role && $role->modules()->where('route', $moduleRoute)->exists(), 403);

        return $next($request);
    }
}
