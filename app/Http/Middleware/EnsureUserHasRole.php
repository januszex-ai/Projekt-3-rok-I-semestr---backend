<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard for role-restricted groups, e.g. `role:officer,admin` (staff) or `role:admin`.
 *
 * Guest → 401, inactive account → 403, role not listed → 403.
 */
class EnsureUserHasRole
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // Fail loudly on a typo in the route definition (e.g. `role:oficer`).
        $allowed = array_map(fn (string $role): UserRole => UserRole::from($role), $roles);

        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        abort_unless($user->is_active, 403, 'Your account is inactive.');
        abort_unless($user->hasRole(...$allowed), 403);

        return $next($request);
    }
}
