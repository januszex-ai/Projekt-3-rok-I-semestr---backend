<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Laravel Password Broker: tokens in `password_reset_tokens` (hashed), valid for 60 minutes,
 * at most one e-mail per account per 60 seconds (config/auth.php).
 */
class PasswordResetController extends Controller
{
    /**
     * Request a password reset link.
     *
     * Always answers 204, whether or not the e-mail belongs to an active account, so the endpoint
     * cannot be used to find out who is registered. If it does, an e-mail with a link to the
     * frontend (`{FRONTEND_URL}/reset-password?token=…&email=…`) is queued. Max 5 requests per minute per IP.
     *
     * @unauthenticated
     */
    public function forgot(ForgotPasswordRequest $request): Response
    {
        // `is_active` is part of the lookup: deactivated accounts never get a link. The broker's status
        // (sent, unknown user, throttled) is deliberately ignored to keep the response neutral.
        Password::broker()->sendResetLink([
            'email' => $request->string('email')->toString(),
            'is_active' => true,
        ]);

        return response()->noContent();
    }

    /**
     * Set a new password.
     *
     * Uses `token` and `email` from the reset link. An invalid, expired or already used token
     * responds 422 (on `token`). The token is single-use. Max 5 requests per minute per IP.
     *
     * @unauthenticated
     */
    public function reset(ResetPasswordRequest $request): Response
    {
        $status = Password::broker()->reset(
            [
                'email' => $request->string('email')->toString(),
                'is_active' => true,
                'token' => $request->string('token')->toString(),
                'password' => $request->string('password')->toString(),
                'password_confirmation' => $request->string('password_confirmation')->toString(),
            ],
            function (User $user, string $password): void {
                // The `hashed` cast hashes the password; a new remember token logs out "remember me" sessions.
                $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
                $user->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // Same message for an unknown e-mail and a wrong/expired token (no account enumeration).
            throw ValidationException::withMessages([
                'token' => 'This password reset link is invalid or has expired.',
            ]);
        }

        return response()->noContent();
    }
}
