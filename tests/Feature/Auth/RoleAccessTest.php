<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The `role` and `active` aliases wired into real routes (as staff/admin groups will use them).
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'auth:sanctum', 'role:officer,admin'])->get('/api/_test/staff', fn () => 'staff');
        Route::middleware(['api', 'auth:sanctum', 'role:admin'])->get('/api/_test/admin', fn () => 'admin');
        Route::middleware(['api', 'auth:sanctum', 'active'])->get('/api/_test/me', fn () => 'me');
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/_test/staff')->assertUnauthorized();
        $this->getJson('/api/_test/admin')->assertUnauthorized();
        $this->getJson('/api/_test/me')->assertUnauthorized();
    }

    public function test_resident(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/_test/staff')->assertForbidden();
        $this->getJson('/api/_test/admin')->assertForbidden();
        $this->getJson('/api/_test/me')->assertOk();
    }

    public function test_officer(): void
    {
        $this->actingAs(User::factory()->officer()->create());

        $this->getJson('/api/_test/staff')->assertOk();
        $this->getJson('/api/_test/admin')->assertForbidden();
    }

    public function test_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/_test/staff')->assertOk();
        $this->getJson('/api/_test/admin')->assertOk();
    }

    public function test_inactive_users_get_403_everywhere(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create());

        $this->getJson('/api/_test/staff')->assertForbidden()->assertJsonPath('message', 'Your account is inactive.');
        $this->getJson('/api/_test/admin')->assertForbidden();
        $this->getJson('/api/_test/me')->assertForbidden()->assertJsonPath('message', 'Your account is inactive.');
    }
}
