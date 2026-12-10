<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AuditLogIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Główny', 'email' => 'admin@example.com']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function entry(array $attributes = []): AuditLog
    {
        return AuditLog::factory()->create($attributes);
    }

    /**
     * @return list<int>
     */
    private function ids(string $query = ''): array
    {
        return $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/audit-logs'.$query)
            ->assertOk()
            ->json('data.*.id');
    }

    public function test_admin_gets_entries_newest_first_with_actor_and_values(): void
    {
        $officer = User::factory()->officer()->create(['name' => 'Anna Urzędniczka', 'email' => 'anna@example.com']);
        $older = $this->entry(['created_at' => Carbon::parse('2026-12-01 10:00:00', 'UTC')]);
        $newer = $this->entry([
            'actor_id' => $officer->id,
            'action' => AuditAction::ReportAssigned,
            'old_values' => ['assigned_to_id' => null],
            'new_values' => ['assigned_to_id' => 5],
            'ip' => '10.0.0.7',
            'created_at' => Carbon::parse('2026-12-02 08:30:00', 'UTC'),
        ]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$newer->id, $older->id])
            ->assertJsonPath('data.0', [
                'id' => $newer->id,
                'action' => 'report.assigned',
                'actor' => ['id' => $officer->id, 'name' => 'Anna Urzędniczka', 'email' => 'anna@example.com'],
                'subject_type' => 'report',
                'subject_id' => $newer->subject_id,
                'old_values' => ['assigned_to_id' => null],
                'new_values' => ['assigned_to_id' => 5],
                'ip' => '10.0.0.7',
                'created_at' => '2026-12-02T08:30:00+00:00',
            ])
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'total']]);
    }

    public function test_entry_without_actor_has_null_actor(): void
    {
        $this->entry(['actor_id' => null]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.actor', null);
    }

    public function test_entries_written_by_the_app_are_listed(): void
    {
        // A real admin change, written through AuditLogger (B059), shows up with its subject.
        $category = Category::factory()->create(['name' => 'Drogi']);
        $this->actingAs($this->admin)->patchJson("/api/v1/admin/categories/{$category->id}", ['name' => 'Drogi gminne'])->assertOk();

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/audit-logs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.action', 'category.updated')
            ->assertJsonPath('data.0.actor.id', $this->admin->id)
            ->assertJsonPath('data.0.subject_type', 'category')
            ->assertJsonPath('data.0.subject_id', $category->id)
            ->assertJsonPath('data.0.new_values', ['name' => 'Drogi gminne']);
    }

    public function test_list_is_paginated_by_15(): void
    {
        AuditLog::factory()->count(16)->create();

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/audit-logs?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_action_filter_keeps_the_given_actions(): void
    {
        $status = $this->entry(['action' => AuditAction::ReportStatusChanged]);
        $role = $this->entry(['action' => AuditAction::UserRoleChanged]);
        $this->entry(['action' => AuditAction::CategoryCreated]);

        $this->assertSame([$role->id], $this->ids('?action[]=user.role_changed'));
        $this->assertEqualsCanonicalizing(
            [$status->id, $role->id],
            $this->ids('?action[]=report.status_changed&action[]=user.role_changed'),
        );
    }

    public function test_actor_filter_keeps_entries_of_one_user(): void
    {
        $officer = User::factory()->officer()->create();
        $mine = $this->entry(['actor_id' => $officer->id]);
        $this->entry();
        $this->entry(['actor_id' => null]);

        $this->assertSame([$mine->id], $this->ids("?actor_id={$officer->id}"));
    }

    public function test_date_filters_are_inclusive_days_in_utc(): void
    {
        $before = $this->entry(['created_at' => Carbon::parse('2026-11-30 23:59:59', 'UTC')]);
        $firstDay = $this->entry(['created_at' => Carbon::parse('2026-12-01 00:00:00', 'UTC')]);
        $lastDay = $this->entry(['created_at' => Carbon::parse('2026-12-03 23:59:59', 'UTC')]);
        $after = $this->entry(['created_at' => Carbon::parse('2026-12-04 00:00:00', 'UTC')]);

        $this->assertSame([$lastDay->id, $firstDay->id], $this->ids('?from=2026-12-01&to=2026-12-03'));
        $this->assertSame([$after->id, $lastDay->id, $firstDay->id], $this->ids('?from=2026-12-01'));
        $this->assertSame([$lastDay->id, $firstDay->id, $before->id], $this->ids('?to=2026-12-03'));
    }

    public function test_filters_combine(): void
    {
        $officer = User::factory()->officer()->create();
        $match = $this->entry(['actor_id' => $officer->id, 'action' => AuditAction::ReportAssigned, 'created_at' => Carbon::parse('2026-12-02', 'UTC')]);
        $this->entry(['actor_id' => $officer->id, 'action' => AuditAction::ReportStatusChanged, 'created_at' => Carbon::parse('2026-12-02', 'UTC')]);
        $this->entry(['actor_id' => $officer->id, 'action' => AuditAction::ReportAssigned, 'created_at' => Carbon::parse('2026-11-02', 'UTC')]);
        $this->entry(['action' => AuditAction::ReportAssigned, 'created_at' => Carbon::parse('2026-12-02', 'UTC')]);

        $this->assertSame(
            [$match->id],
            $this->ids("?action[]=report.assigned&actor_id={$officer->id}&from=2026-12-01&to=2026-12-31"),
        );
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/audit-logs?action[]=report.deleted&actor_id=999999&from=01-12-2026&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['action.0', 'actor_id', 'from', 'page']);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/audit-logs?from=2026-12-10&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to']);
    }

    public function test_officer_is_forbidden(): void
    {
        $this->actingAs(User::factory()->officer()->create())
            ->getJson('/api/v1/admin/audit-logs')
            ->assertForbidden();
    }

    public function test_resident_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/admin/audit-logs')
            ->assertForbidden();
    }

    public function test_inactive_admin_is_forbidden(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->getJson('/api/v1/admin/audit-logs')
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $this->getJson('/api/v1/admin/audit-logs')->assertUnauthorized();
    }

    public function test_the_log_is_read_only(): void
    {
        $entry = $this->entry();

        foreach (['postJson', 'patchJson', 'deleteJson'] as $method) {
            $this->actingAs($this->admin)->{$method}('/api/v1/admin/audit-logs')->assertStatus(405);
        }
        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/audit-logs/{$entry->id}")->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['id' => $entry->id]);
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/admin/audit-logs.get');

        $this->assertNotNull($operation, 'GET /v1/admin/audit-logs is missing from the OpenAPI document');
        foreach (['200', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertEqualsCanonicalizing(
            ['action[]', 'actor_id', 'from', 'to', 'page'],
            array_column($operation['parameters'], 'name'),
        );
        $this->assertSame(
            ['id', 'action', 'actor', 'subject_type', 'subject_id', 'old_values', 'new_values', 'ip', 'created_at'],
            $docs->json('components.schemas.AuditLogResource.required'),
        );
    }
}
