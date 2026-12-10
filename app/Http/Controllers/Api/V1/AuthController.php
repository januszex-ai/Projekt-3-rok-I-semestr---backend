<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Sanctum SPA cookie authentication. The SPA first calls `GET /sanctum/csrf-cookie`, then sends
 * the `X-XSRF-TOKEN` header with every write request; the session lives in an HTTP-only cookie.
 */
class AuthController extends Controller
{
    /**
     * Register a resident account and sign it in.
     *
     * @unauthenticated
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $this->ensureStatefulRequest($request);

        $user = User::query()->create($request->validated());

        event(new Registered($user));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    /**
     * Sign in with e-mail and password.
     *
     * Wrong credentials respond 422 (on `email`), a deactivated account 403, and more than
     * 5 attempts per minute for the same e-mail and IP 429.
     *
     * @unauthenticated
     */
    public function login(LoginRequest $request): UserResource
    {
        $this->ensureStatefulRequest($request);

        $user = $request->credentialsUser();

        abort_unless($user->is_active, 403, 'Your account is inactive.');

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return new UserResource($user);
    }

    /**
     * Sign out and invalidate the session.
     */
    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /**
     * The signed-in user.
     */
    public function me(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UserResource($user);
    }

    /**
     * Sanctum starts a session only for requests from a stateful frontend domain. Without it
     * the cookie login cannot work, so answer 400 with a hint instead of a 500.
     */
    private function ensureStatefulRequest(Request $request): void
    {
        abort_unless(
            $request->hasSession(),
            400,
            'Cookie authentication only: send the request from a frontend origin listed in SANCTUM_STATEFUL_DOMAINS (Origin or Referer header), after GET /sanctum/csrf-cookie.',
        );
    }
}
