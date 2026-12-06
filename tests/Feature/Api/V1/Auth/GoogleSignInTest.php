<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;
use RuntimeException;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = '/api/v1/auth/google/callback?state=abc&code=xyz';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-secret',
            'services.google.redirect' => 'http://localhost:8000/api/v1/auth/google/callback',
            'menel.frontend_url' => 'http://spa.menel.test',
        ]);
    }

    private function frontend(string $query): string
    {
        return 'http://spa.menel.test/auth/google/callback?'.$query;
    }

    private function fakeGoogleUser(string $id = '1098765432', string $email = 'anna@gmail.com', bool $verified = true, string $name = 'Anna Nowak'): void
    {
        $googleUser = (new GoogleUser)
            ->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $verified, 'name' => $name])
            ->map(['id' => $id, 'name' => $name, 'email' => $email]);

        Socialite::shouldReceive('driver->user')->andReturn($googleUser);
    }

    public function test_redirect_sends_the_browser_to_google_with_state(): void
    {
        $response = $this->get('/api/v1/auth/google/redirect')->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('test-client-id', $query['client_id']);
        $this->assertSame('http://localhost:8000/api/v1/auth/google/callback', $query['redirect_uri']);
        $this->assertSame('openid profile email', $query['scope']);
        $this->assertSame(session('state'), $query['state']);
        $this->assertSame(40, strlen($query['state']));
    }

    public function test_new_google_user_becomes_a_signed_in_resident(): void
    {
        $this->fakeGoogleUser(email: 'Anna@Gmail.com');

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=success'));

        $user = User::query()->sole();
        $this->assertSame('anna@gmail.com', $user->email);
        $this->assertSame('Anna Nowak', $user->name);
        $this->assertSame('1098765432', $user->google_id);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(UserRole::Resident, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_existing_account_is_linked_by_verified_email(): void
    {
        $existing = User::factory()->officer()->create(['email' => 'anna@gmail.com', 'password' => 'Secret-pass-1', 'email_verified_at' => null]);

        $this->fakeGoogleUser(email: 'ANNA@gmail.com');

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=success'));

        $this->assertSame(1, User::query()->count());
        $linked = $existing->fresh();
        $this->assertSame('1098765432', $linked->google_id);
        $this->assertNotNull($linked->email_verified_at);
        $this->assertSame(UserRole::Officer, $linked->role);
        $this->assertTrue(Hash::check('Secret-pass-1', $linked->password), 'the password login keeps working');
        $this->assertAuthenticatedAs($linked, 'web');
    }

    public function test_linked_account_is_found_by_google_id_even_if_the_email_changed(): void
    {
        $linked = User::factory()->create(['email' => 'old@example.com', 'google_id' => '1098765432']);

        $this->fakeGoogleUser(email: 'new@gmail.com');

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=success'));

        $this->assertSame(1, User::query()->count());
        $this->assertSame('old@example.com', $linked->fresh()->email);
        $this->assertAuthenticatedAs($linked, 'web');
    }

    public function test_unverified_email_is_never_linked_or_registered(): void
    {
        $existing = User::factory()->create(['email' => 'anna@gmail.com']);

        $this->fakeGoogleUser(verified: false);

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=error&reason=email_unverified'));

        $this->assertSame(1, User::query()->count());
        $this->assertNull($existing->fresh()->google_id);
        $this->assertGuest('web');
    }

    public function test_unverified_email_does_not_create_an_account(): void
    {
        $this->fakeGoogleUser(verified: false);

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=error&reason=email_unverified'));

        $this->assertDatabaseCount('users', 0);
    }

    public function test_inactive_linked_user_is_blocked(): void
    {
        User::factory()->inactive()->create(['google_id' => '1098765432']);
        $this->fakeGoogleUser();

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=error&reason=account_inactive'));

        $this->assertGuest('web');
    }

    public function test_inactive_user_found_by_email_is_blocked(): void
    {
        User::factory()->inactive()->create(['email' => 'anna@gmail.com']);
        $this->fakeGoogleUser();

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=error&reason=account_inactive'));

        $this->assertGuest('web');
    }

    public function test_user_who_denies_access_is_sent_back_as_cancelled(): void
    {
        Socialite::shouldReceive('driver')->never();

        $this->get('/api/v1/auth/google/callback?error=access_denied&state=abc')
            ->assertRedirect($this->frontend('status=error&reason=cancelled'));

        $this->assertDatabaseCount('users', 0);
    }

    public function test_callback_without_the_session_state_is_rejected(): void
    {
        // Real Socialite: the state in the URL does not match the (empty) session, e.g. a forged link.
        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=error&reason=invalid_state'));

        $this->assertGuest('web');
    }

    public function test_invalid_state_from_socialite_is_reported(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=error&reason=invalid_state'));
    }

    public function test_any_other_google_error_redirects_with_failed(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new RuntimeException('Google is down'));

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=error&reason=failed'));

        $this->assertGuest('web');
    }

    public function test_signed_in_session_works_with_the_auth_endpoints(): void
    {
        $this->fakeGoogleUser();

        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=success'));

        // In-process tests keep the guard's user instance between requests; a real next request loads
        // it from the database (otherwise JsonResource answers 201 for a model created in this process).
        auth('web')->setUser(User::query()->sole());

        config(['sanctum.stateful' => ['spa.menel.test']]);
        $this->withHeaders(['Origin' => 'http://spa.menel.test', 'Referer' => 'http://spa.menel.test/'])
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'anna@gmail.com')
            ->assertJsonPath('data.role', 'resident');
    }

    public function test_google_account_cannot_use_password_login(): void
    {
        $this->fakeGoogleUser();
        $this->get(self::CALLBACK)->assertRedirect($this->frontend('status=success'));
        auth('web')->logout();

        config(['sanctum.stateful' => ['spa.menel.test']]);
        $this->withHeaders(['Origin' => 'http://spa.menel.test', 'Referer' => 'http://spa.menel.test/'])
            ->postJson('/api/v1/auth/login', ['email' => 'anna@gmail.com', 'password' => 'anything'])
            ->assertUnprocessable();
    }

    public function test_openapi_documents_both_redirect_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();

        foreach (['redirect', 'callback'] as $endpoint) {
            $operation = $docs->json("paths./v1/auth/google/{$endpoint}.get");
            $this->assertSame([], $operation['security']);
            $this->assertArrayHasKey('302', $operation['responses']);
            $this->assertArrayHasKey('Location', $operation['responses']['302']['headers']);
        }
        $this->assertStringContainsString('account_inactive', $docs->json('paths./v1/auth/google/callback.get.description'));
    }
}
