<?php

namespace App\Actions;

use App\Exceptions\GoogleSignInException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Contracts\User as SocialiteUser;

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
