<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Panelga faqat faol admin / moderator kiradi: ->middleware('role:admin,moderator') */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $u = $request->user();
        if (! $u || ! $u->active || ($roles && ! in_array($u->role, $roles, true))) {
            abort(403);
        }
        return $next($request);
    }
}
