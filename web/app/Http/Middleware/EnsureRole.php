<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only for the listed roles, e.g. ->middleware('role:police').
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->roleKey(), $roles, true)) {
            abort(403, 'This page is for '.implode(' or ', $roles).' accounts.');
        }

        return $next($request);
    }
}
