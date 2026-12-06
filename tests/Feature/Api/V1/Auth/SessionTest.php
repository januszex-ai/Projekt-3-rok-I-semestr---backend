<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;

/**
 * GET /auth/me and POST /auth/logout, plus the SPA cookie/CORS setup.
 */
class SessionTest extends AuthTestCase
{
    public function test_me_returns_the_signed_in_user(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user, 'web')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => 'admin']]);
    }

    public function test_me_without_session_is_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_me_for_a_deactivated_account_is_403(): void
    {
        $this->actingAs(User::factory()->inactive()->create(), 'web')
            ->getJson('/api/v1/auth/me')
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');
    }

    public function test_full_flow_login_me_logout(): void
    {
        $user = User::factory()->create(['password' => 'Secret-pass-1']);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Secret-pass-1'])->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_logout_requires_a_session(): void
    {
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
    }

    public function test_csrf_cookie_endpoint_sets_the_xsrf_cookie_with_cors_credentials(): void
    {
        $this->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN', null, false);

        $origin = config('cors.allowed_origins')[0];
        $this->withHeaders(['Origin' => $origin])
            ->getJson('/sanctum/csrf-cookie')
            ->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_openapi_documents_the_auth_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();

        $this->assertSame([], $docs->json('paths./v1/auth/register.post.security'));
        $this->assertSame([], $docs->json('paths./v1/auth/login.post.security'));
        $this->assertArrayNotHasKey('security', $docs->json('paths./v1/auth/me.get'));
        $this->assertArrayNotHasKey('security', $docs->json('paths./v1/auth/logout.post'));

        foreach (['201', '422'] as $status) {
            $this->assertArrayHasKey($status, $docs->json('paths./v1/auth/register.post.responses'));
        }
        foreach (['200', '403', '422', '429'] as $status) {
            $this->assertArrayHasKey($status, $docs->json('paths./v1/auth/login.post.responses'));
        }
        $this->assertArrayHasKey('204', $docs->json('paths./v1/auth/logout.post.responses'));
        $this->assertArrayHasKey('401', $docs->json('paths./v1/auth/me.get.responses'));

        $this->assertEqualsCanonicalizing(['email', 'password', 'remember'], array_keys($docs->json('components.schemas.LoginRequest.properties')));
        $this->assertEqualsCanonicalizing(['name', 'email', 'password', 'password_confirmation'], $docs->json('components.schemas.RegisterRequest.required'));
        $this->assertEqualsCanonicalizing(['id', 'name', 'email', 'role'], $docs->json('components.schemas.UserResource.required'));
    }
}
