<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;

class LoginTest extends AuthTestCase
{
    private function recallerCookie(): string
    {
        $guard = Auth::guard('web');
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return $guard->getRecallerName();
    }

    public function test_user_can_log_in(): void
    {
        $user = User::factory()->officer()->create(['email' => 'jan@example.com', 'password' => 'Secret-pass-1']);

        $this->postJson('/api/v1/auth/login', ['email' => 'Jan@Example.com', 'password' => 'Secret-pass-1'])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $user->id, 'name' => $user->name, 'email' => 'jan@example.com', 'role' => 'officer']])
            ->assertCookieMissing($this->recallerCookie());

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_remember_me_sets_the_remember_cookie(): void
    {
        $user = User::factory()->create(['password' => 'Secret-pass-1']);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Secret-pass-1', 'remember' => true])
            ->assertOk()
            ->assertCookie($this->recallerCookie());

        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_wrong_password_is_422(): void
    {
        $user = User::factory()->create(['password' => 'Secret-pass-1']);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'These credentials do not match our records.']);

        $this->assertGuest('web');
    }

    public function test_unknown_email_gets_the_same_422(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'Secret-pass-1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'These credentials do not match our records.']);
    }

    public function test_account_without_password_cannot_log_in_with_a_password(): void
    {
        $user = User::factory()->google()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => ''])
            ->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'anything'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertGuest('web');
    }

    public function test_inactive_user_gets_403(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'Secret-pass-1']);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Secret-pass-1'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');

        $this->assertGuest('web');
    }

    public function test_inactive_user_with_wrong_password_gets_422_not_403(): void
    {
        $user = User::factory()->inactive()->create(['password' => 'Secret-pass-1']);

        // The account state is revealed only to someone who knows the password.
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing email' => [['password' => 'x'], 'email'],
            'invalid email' => [['email' => 'not-an-email', 'password' => 'x'], 'email'],
            'missing password' => [['email' => 'a@example.com'], 'password'],
            'remember not boolean' => [['email' => 'a@example.com', 'password' => 'x', 'remember' => 'yes please'], 'remember'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_rejected(array $payload, string $field): void
    {
        $this->postJson('/api/v1/auth/login', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_login_is_limited_to_five_attempts_per_minute(): void
    {
        $user = User::factory()->create(['password' => 'Secret-pass-1']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertUnprocessable();
        }

        // Even the correct password is refused until the minute passes.
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Secret-pass-1'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        $this->assertGuest('web');

        $this->travel(61)->seconds();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Secret-pass-1'])->assertOk();
    }

    public function test_rate_limit_is_per_email(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'victim@example.com', 'password' => 'wrong'])->assertUnprocessable();
        }

        $other = User::factory()->create(['password' => 'Secret-pass-1']);
        $this->postJson('/api/v1/auth/login', ['email' => $other->email, 'password' => 'Secret-pass-1'])->assertOk();
    }

    public function test_request_from_a_non_frontend_origin_gets_400(): void
    {
        $user = User::factory()->create(['password' => 'Secret-pass-1']);

        $this->withHeaders(['Origin' => 'http://evil.example', 'Referer' => 'http://evil.example/'])
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Secret-pass-1'])
            ->assertStatus(400);

        $this->assertGuest('web');
    }
}
