<?php

namespace App\Actions;

use App\Exceptions\GoogleSignInException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Maps a Google account to a local user:
 *  1. a user already linked by `google_id`;
 *  2. otherwise a user with the same (Google-verified) e-mail, which gets linked;
 *  3. otherwise a new resident without a password.
 */
class ResolveGoogleUser
{
    /**
     * @throws GoogleSignInException when Google has not verified the e-mail (no linking, no account)
     */
    public function handle(SocialiteUser $googleUser): User
    {
        $googleId = (string) $googleUser->getId();

        $linked = User::query()->where('google_id', $googleId)->first();
        if ($linked !== null) {
            return $linked;
        }

        $email = mb_strtolower(trim((string) $googleUser->getEmail()));
        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : [];

        // An unverified address could belong to someone else: never link or create an account for it.
        if ($email === '' || ($raw['email_verified'] ?? false) !== true) {
            throw new GoogleSignInException('email_unverified');
        }

        return DB::transaction(function () use ($email, $googleId, $googleUser): User {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($user === null) {
                $user = new User;
                $user->name = trim((string) $googleUser->getName()) ?: strstr($email, '@', true);
                $user->email = $email;
                $user->password = null;
            }

            $user->google_id = $googleId;
            $user->email_verified_at ??= now();
            $user->save();

            return $user;
        });
    }
}
