<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ResolveGoogleUser;
use App\Exceptions\GoogleSignInException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

/**
 * Google sign-in (OAuth 2.0 via Socialite). Both endpoints are full-page browser navigations,
 * not XHR calls: the SPA links to `/redirect`, and Google sends the browser back to `/callback`,
 * which signs the user in (session cookie) and redirects to the SPA.
 */
class GoogleAuthController extends Controller
{
    /**
     * Start Google sign-in.
     *
     * Open this URL in the browser (link or `window.location`), not with `fetch`/axios.
     * Responds 302 to Google's consent screen; the OAuth `state` is kept in the session.
     *
     * @unauthenticated
     */
    public function redirect(): RedirectResponse
    {
        /** @var GoogleProvider $google */
        $google = Socialite::driver('google');

        return $google->redirect();
    }

    /**
     * Finish Google sign-in.
     *
     * Called by Google, not by the SPA. Always responds 302 to the SPA page
     * `{FRONTEND_URL}/auth/google/callback`:
     * - `?status=success` — signed in, the session cookie is set (load the user with `GET /auth/me`);
     * - `?status=error&reason=<code>` — not signed in; `reason` is one of `cancelled`
     *   (the user denied access), `invalid_state` (expired or forged request, start again),
     *   `email_unverified` (Google has not verified the e-mail), `account_inactive`
     *   (the account was deactivated by an administrator) or `failed` (any other error).
     *
     * @unauthenticated
     */
    public function callback(Request $request, ResolveGoogleUser $resolveGoogleUser): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->toFrontend(['status' => 'error', 'reason' => 'cancelled']);
        }

        try {
            $user = $resolveGoogleUser->handle(Socialite::driver('google')->user());
        } catch (InvalidStateException) {
            return $this->toFrontend(['status' => 'error', 'reason' => 'invalid_state']);
        } catch (GoogleSignInException $e) {
            return $this->toFrontend(['status' => 'error', 'reason' => $e->reason]);
        } catch (Throwable $e) {
            Log::warning('Google sign-in failed.', ['exception' => $e]);

            return $this->toFrontend(['status' => 'error', 'reason' => 'failed']);
        }

        if (! $user->is_active) {
            return $this->toFrontend(['status' => 'error', 'reason' => 'account_inactive']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return $this->toFrontend(['status' => 'success']);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function toFrontend(array $query): RedirectResponse
    {
        return redirect()->away(
            config('menel.frontend_url').config('menel.google_frontend_callback_path').'?'.http_build_query($query),
        );
    }
}
