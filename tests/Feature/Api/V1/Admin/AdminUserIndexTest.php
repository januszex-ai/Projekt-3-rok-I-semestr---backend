<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Główny', 'email' => 'admin@example.com']);
    }

    public function test_admin_gets_all_users_sorted_by_name_with_pagination(): void
    {
        $officer = User::factory()->officer()->create(['name' => 'Bartosz Nowak', 'email' => 'bartosz@example.com']);
        $inactive = User::factory()->inactive()->create(['name' => 'Celina Nieaktywna']);
        $resident = User::factory()->create(['name' => 'Adam Mieszkaniec']);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$resident->id, $this->admin->id, $officer->id, $inactive->id])
            ->assertJsonPath('data.2', [
                'id' => $officer->id,
                'name' => 'Bartosz Nowak',
                'email' => 'bartosz@example.com',
                'role' => 'officer',
                'is_active' => true,
                'created_at' => $officer->created_at->toIso8601String(),
            ])
            ->assertJsonPath('data.3.is_active', false)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 4)
            ->assertJsonStructure(['data', 'links' => ['first', 'next'], 'meta' => ['current_page', 'last_page', 'total']]);
    }

    public function test_list_is_paginated_by_15(): void
    {
        User::factory()->count(16)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/users?page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 17);
    }

    public function test_search_matches_name_or_e_mail_fragment(): void
    {
        $byName = User::factory()->create(['name' => 'Jan Kowalski', 'email' => 'jan@example.com']);
        $byEmail = User::factory()->create(['name' => 'Anna Nowak', 'email' => 'akowalska@example.com']);
        User::factory()->create(['name' => 'Piotr Zieliński', 'email' => 'piotr@example.com']);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/users?search=KOWAL')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$byEmail->id, $byName->id]);
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        $match = User::factory()->create(['name' => 'Użytkownik 100% aktywny']);
        User::factory()->create(['name' => 'Użytkownik 1000 aktywny']);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/users?search='.urlencode('100%'))
            ->assertOk()
            ->assertJsonPath('data.*.id', [$match->id]);
    }

    public function test_role_filter_keeps_one_role_and_combines_with_search(): void
    {
        $officer = User::factory()->officer()->create(['name' => 'Ewa Urzędniczka']);
        User::factory()->officer()->create(['name' => 'Zenon Urzędnik']);
        User::factory()->create(['name' => 'Ewa Mieszkanka']);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/users?role=officer&search=Ewa')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$officer->id]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/users?role=admin')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$this->admin->id]);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/users?role=contractor&page=0&search='.str_repeat('a', 256))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'page', 'search']);
    }

    public function test_officer_is_forbidden(): void
    {
        $this->actingAs(User::factory()->officer()->create())
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }

    public function test_resident_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }

    public function test_inactive_admin_is_forbidden(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/admin/users.get');

        $this->assertNotNull($operation, 'GET /v1/admin/users is missing from the OpenAPI document');
        foreach (['200', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertEqualsCanonicalizing(
            ['search', 'role', 'page'],
            array_column($operation['parameters'], 'name'),
        );
        $this->assertSame(
            ['id', 'name', 'email', 'role', 'is_active', 'created_at'],
            $docs->json('components.schemas.AdminUserResource.required'),
        );
    }
}
