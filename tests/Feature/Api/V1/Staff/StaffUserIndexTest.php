<?php

namespace Tests\Feature\Api\V1\Staff;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffUserIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_get_active_officers_and_admins_sorted_by_name(): void
    {
        $officer = User::factory()->officer()->create(['name' => 'Bartosz Nowak']);
        $admin = User::factory()->admin()->create(['name' => 'Anna Kowalska']);
        User::factory()->officer()->inactive()->create(['name' => 'Celina Nieaktywna']);
        User::factory()->admin()->inactive()->create(['name' => 'Damian Nieaktywny']);
        User::factory()->create(['name' => 'Adam Mieszkaniec']); // resident

        $this->actingAs($officer)
            ->getJson('/api/v1/staff/users')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $admin->id, 'name' => 'Anna Kowalska', 'role' => 'admin'],
                ['id' => $officer->id, 'name' => 'Bartosz Nowak', 'role' => 'officer'],
            ]]);
    }

    public function test_admin_can_list_staff(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson('/api/v1/staff/users')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$admin->id]);
    }

    public function test_response_contains_no_e_mail(): void
    {
        $officer = User::factory()->officer()->create(['email' => 'urzednik@example.com']);

        $response = $this->actingAs($officer)->getJson('/api/v1/staff/users')->assertOk();

        $this->assertSame(['id', 'name', 'role'], array_keys($response->json('data.0')));
        $this->assertStringNotContainsString('urzednik@example.com', $response->getContent());
    }

    public function test_resident_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/staff/users')
            ->assertForbidden();
    }

    public function test_inactive_officer_is_forbidden(): void
    {
        $this->actingAs(User::factory()->officer()->inactive()->create())
            ->getJson('/api/v1/staff/users')
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $this->getJson('/api/v1/staff/users')->assertUnauthorized();
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/staff/users.get');

        $this->assertNotNull($operation, 'GET /v1/staff/users is missing from the OpenAPI document');
        foreach (['200', '401', '403'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertSame(['id', 'name', 'role'], $docs->json('components.schemas.StaffMemberResource.required'));
    }
}
