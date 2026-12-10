<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks deactivated accounts (403) on routes for any signed-in user (alias `active`).
 * Use after `auth:sanctum`; guests pass through so `auth` can answer 401.
 * Role-restricted routes do not need it: `role:...` already checks `is_active`.
 */
class EnsureUserIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user instanceof User && ! $user->is_active, 403, 'Your account is inactive.');

        return $next($request);
    }
}
