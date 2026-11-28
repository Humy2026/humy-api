<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless($request->user(), 401, 'Unauthenticated.');
        abort_unless(
            in_array($request->user()->role->value, $roles, true),
            403,
            'No tienes permiso para realizar esta acción.',
        );

        return $next($request);
    }
}
