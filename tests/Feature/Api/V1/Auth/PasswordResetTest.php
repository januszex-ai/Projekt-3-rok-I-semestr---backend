<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;

class PasswordResetTest extends AuthTestCase
{
    private const NEW_PASSWORD = 'NoweHaslo123';

    protected function setUp(): void
    {
        parent::setUp();

        config(['menel.frontend_url' => 'https://menel.example']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function resetPayload(User $user, string $token, array $overrides = []): array
    {
        return array_merge([
            'token' => $token,
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $overrides);
    }

    public function test_reset_link_is_sent_to_an_existing_account(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'jan@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => ' Jan@Example.com '])->assertNoContent();

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $expectedUrl = 'https://menel.example/reset-password?token='.$notification->token.'&email=jan%40example.com';

            return $mail->subject === 'Reset hasła w MENEL'
                && $mail->actionUrl === $expectedUrl
                && Password::broker()->tokenExists($user, $notification->token);
        });
        Notification::assertCount(1);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'jan@example.com']);
    }

    public function test_reset_mail_is_polish_and_queued(): void
    {
        $user = User::factory()->create();
        $notification = new ResetPasswordNotification('abc123');

        $html = (string) $notification->toMail($user)->render();

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertStringContainsString('Ustaw nowe hasło', $html);
        $this->assertStringContainsString('Link jest ważny przez 60 minut.', $html);
        $this->assertStringContainsString('https://menel.example/reset-password?token=abc123', $html);
    }

    public function test_response_is_neutral_for_an_unknown_e_mail(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertNoContent();

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_inactive_account_gets_no_link_and_the_same_response(): void
    {
        Notification::fake();
        User::factory()->inactive()->create(['email' => 'blocked@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'blocked@example.com'])->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_repeated_request_within_a_minute_is_neutral_and_sends_one_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertNoContent();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertNoContent();

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    }

    public function test_forgot_password_is_rate_limited_per_ip(): void
    {
        Notification::fake();

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => "user{$i}@example.com"])->assertNoContent();
        }

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'user6@example.com'])->assertTooManyRequests();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidEmails(): array
    {
        return [
            'missing' => [null],
            'not an e-mail' => ['jan'],
            'not a string' => [['a']],
        ];
    }

    #[DataProvider('invalidEmails')]
    public function test_forgot_password_validates_the_e_mail(mixed $email): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create(['email' => 'jan@example.com', 'remember_token' => 'old-token']);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token, ['email' => 'JAN@example.com']))
            ->assertNoContent();

        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertNotSame('old-token', $user->remember_token);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event): bool => $event->user->is($user));
    }

    public function test_user_can_log_in_with_the_new_password(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token))->assertNoContent();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD])->assertOk();
    }

    public function test_invalid_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $original = $user->password;
        Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, 'wrong-token'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['token' => 'This password reset link is invalid or has expired.']);

        $this->assertSame($original, $user->fresh()?->password);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->travel(61)->minutes();

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    public function test_token_is_still_valid_just_before_60_minutes(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->travel(59)->minutes();

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token))->assertNoContent();
    }

    public function test_token_cannot_be_used_twice(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token))->assertNoContent();
        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token, [
            'password' => 'InneHaslo456',
            'password_confirmation' => 'InneHaslo456',
        ]))->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_token_of_another_account_is_rejected(): void
    {
        $owner = User::factory()->create();
        $victim = User::factory()->create();
        $token = Password::broker()->createToken($owner);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($victim, $token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    public function test_unknown_e_mail_gets_the_same_error_as_a_bad_token(): void
    {
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'anything',
            'email' => 'nobody@example.com',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors(['token' => 'This password reset link is invalid or has expired.']);
    }

    public function test_inactive_account_cannot_reset(): void
    {
        $user = User::factory()->inactive()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidResets(): array
    {
        return [
            'missing token' => [['token' => null], 'token'],
            'missing e-mail' => [['email' => null], 'email'],
            'password too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'confirmation mismatch' => [['password_confirmation' => 'Different123'], 'password'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidResets')]
    public function test_reset_password_validates_input(array $overrides, string $field): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', $this->resetPayload($user, $token, $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_openapi_documents_the_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $forgot = $docs->json('paths./v1/auth/forgot-password.post');
        $reset = $docs->json('paths./v1/auth/reset-password.post');

        $this->assertNotNull($forgot, 'POST /v1/auth/forgot-password is missing from the OpenAPI document');
        $this->assertNotNull($reset, 'POST /v1/auth/reset-password is missing from the OpenAPI document');
        $this->assertSame([], $forgot['security']);
        $this->assertSame([], $reset['security']);
        foreach (['204', '422', '429'] as $status) {
            $this->assertArrayHasKey($status, $forgot['responses']);
            $this->assertArrayHasKey($status, $reset['responses']);
        }
        $this->assertEqualsCanonicalizing(
            ['token', 'email', 'password', 'password_confirmation'],
            $docs->json('components.schemas.ResetPasswordRequest.required'),
        );
        $this->assertSame(['email'], $docs->json('components.schemas.ForgotPasswordRequest.required'));
    }
}
