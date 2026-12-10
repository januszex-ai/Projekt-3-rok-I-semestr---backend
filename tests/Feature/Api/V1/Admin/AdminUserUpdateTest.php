<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminUserUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    private function url(User $user): string
    {
        return "/api/v1/admin/users/{$user->id}";
    }

    public function test_admin_can_change_a_role(): void
    {
        $user = User::factory()->create(['name' => 'Jan Kowalski', 'email' => 'jan@example.com']);

        $this->actingAs($this->admin)
            ->patchJson($this->url($user), ['role' => 'officer'])
            ->assertOk()
            ->assertJsonPath('data', [
                'id' => $user->id,
                'name' => 'Jan Kowalski',
                'email' => 'jan@example.com',
                'role' => 'officer',
                'is_active' => true,
                'created_at' => $user->created_at->toIso8601String(),
            ]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'officer', 'is_active' => true]);

        $entry = AuditLog::query()->sole();
        $this->assertSame(AuditAction::UserRoleChanged, $entry->action);
        $this->assertSame('user', $entry->subject_type);
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertSame(['role' => 'resident'], $entry->old_values);
        $this->assertSame(['role' => 'officer'], $entry->new_values);
    }

    public function test_admin_can_promote_another_user_to_admin(): void
    {
        $officer = User::factory()->officer()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($officer), ['role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');

        $this->assertDatabaseHas('users', ['id' => $officer->id, 'role' => 'admin']);
    }

    public function test_admin_can_deactivate_a_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($user), ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);

        $entry = AuditLog::query()->sole();
        $this->assertSame(AuditAction::UserActivationChanged, $entry->action);
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertSame(['is_active' => true], $entry->old_values);
        $this->assertSame(['is_active' => false], $entry->new_values);
    }

    public function test_deactivated_user_can_no_longer_use_the_api(): void
    {
        $officer = User::factory()->officer()->create();

        $this->actingAs($this->admin)->patchJson($this->url($officer), ['is_active' => false])->assertOk();

        $this->actingAs($officer->refresh())->getJson('/api/v1/staff/reports')->assertForbidden();
        $this->actingAs($officer)->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_admin_can_reactivate_a_user(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($user), ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => true]);
        $entry = AuditLog::query()->sole();
        $this->assertSame(AuditAction::UserActivationChanged, $entry->action);
        $this->assertSame(['is_active' => true], $entry->new_values);
    }

    public function test_role_and_active_flag_can_change_together_with_one_audit_entry_each(): void
    {
        $officer = User::factory()->officer()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($officer), ['role' => 'resident', 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.role', 'resident')
            ->assertJsonPath('data.is_active', false);

        $this->assertEqualsCanonicalizing(
            [AuditAction::UserRoleChanged->value, AuditAction::UserActivationChanged->value],
            AuditLog::query()->pluck('action')->map->value->all(),
        );
    }

    public function test_unchanged_values_write_no_audit_entry(): void
    {
        $officer = User::factory()->officer()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($officer), ['role' => 'officer', 'is_active' => true])
            ->assertOk();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_deactivation_ends_the_users_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $other = User::factory()->create();
        foreach (['target-session-1' => $user, 'target-session-2' => $user, 'other-session' => $other] as $id => $owner) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $owner->id,
                'payload' => '',
                'last_activity' => now()->getTimestamp(),
            ]);
        }

        $this->actingAs($this->admin)->patchJson($this->url($user), ['is_active' => false])->assertOk();

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session', 'user_id' => $other->id]);
        $this->assertNotSame('old-remember-token', $user->refresh()->getRememberToken());
    }

    public function test_role_change_alone_keeps_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        DB::table('sessions')->insert(['id' => 'target-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        $this->actingAs($this->admin)->patchJson($this->url($user), ['role' => 'officer'])->assertOk();

        $this->assertDatabaseHas('sessions', ['id' => 'target-session']);
        $this->assertSame('old-remember-token', $user->refresh()->getRememberToken());
    }

    public function test_deactivation_clears_assignments_of_open_reports_only(): void
    {
        $officer = User::factory()->officer()->create();
        $colleague = User::factory()->officer()->create();
        $assigned = Report::factory()->assignedTo($officer)->create();
        $inProgress = Report::factory()->assignedTo($officer)->withStatus(ReportStatus::InProgress)->create();
        $resolved = Report::factory()->assignedTo($officer)->withStatus(ReportStatus::Resolved)->create();
        $colleagues = Report::factory()->assignedTo($colleague)->create();

        $this->actingAs($this->admin)->patchJson($this->url($officer), ['is_active' => false])->assertOk();

        $this->assertDatabaseHas('reports', ['id' => $assigned->id, 'status' => 'assigned', 'assigned_to_id' => null]);
        $this->assertDatabaseHas('reports', ['id' => $inProgress->id, 'status' => 'in_progress', 'assigned_to_id' => null]);
        $this->assertDatabaseHas('reports', ['id' => $resolved->id, 'status' => 'resolved', 'assigned_to_id' => $officer->id]);
        $this->assertDatabaseHas('reports', ['id' => $colleagues->id, 'assigned_to_id' => $colleague->id]);
        $this->assertDatabaseCount('report_status_changes', 0);

        $entries = AuditLog::query()->where('action', AuditAction::ReportUnassigned)->orderBy('subject_id')->get();
        $this->assertSame([$assigned->id, $inProgress->id], $entries->pluck('subject_id')->all());
        foreach ($entries as $entry) {
            $this->assertSame('report', $entry->subject_type);
            $this->assertSame($this->admin->id, $entry->actor_id);
            $this->assertSame(['assigned_to_id' => $officer->id], $entry->old_values);
            $this->assertSame(['assigned_to_id' => null], $entry->new_values);
        }
    }

    public function test_reactivation_does_not_touch_reports(): void
    {
        $officer = User::factory()->officer()->inactive()->create();
        $report = Report::factory()->assignedTo($officer)->create();

        $this->actingAs($this->admin)->patchJson($this->url($officer), ['is_active' => true])->assertOk();

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'assigned_to_id' => $officer->id]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonAdminRoles(): array
    {
        return ['officer' => ['officer'], 'resident' => ['resident']];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_admin_cannot_demote_themselves(string $role): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url($this->admin), ['role' => $role])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role' => 'You cannot remove your own admin role.']);

        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'role' => 'admin']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url($this->admin), ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_active' => 'You cannot deactivate your own account.']);

        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'is_active' => true]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_self_demotion_rejects_the_whole_request(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url($this->admin), ['role' => 'officer', 'is_active' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);

        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'role' => 'admin']);
    }

    public function test_admin_may_send_their_own_unchanged_values(): void
    {
        $this->actingAs($this->admin)
            ->patchJson($this->url($this->admin), ['role' => 'admin', 'is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_admin_can_demote_another_admin(): void
    {
        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($otherAdmin), ['role' => 'officer'])
            ->assertOk()
            ->assertJsonPath('data.role', 'officer');
    }

    public function test_empty_body_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($user), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'is_active']);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($user), ['role' => 'contractor', 'is_active' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role', 'is_active']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'resident', 'is_active' => true]);
    }

    public function test_unknown_user_is_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/v1/admin/users/999999', ['role' => 'officer'])
            ->assertNotFound();
    }

    public function test_officer_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs(User::factory()->officer()->create())
            ->patchJson($this->url($user), ['role' => 'officer'])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'resident']);
    }

    public function test_resident_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson($this->url($user), ['role' => 'admin'])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'resident']);
    }

    public function test_inactive_admin_is_forbidden(): void
    {
        $user = User::factory()->create();

        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->patchJson($this->url($user), ['role' => 'officer'])
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $user = User::factory()->create();

        $this->patchJson($this->url($user), ['role' => 'officer'])->assertUnauthorized();
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/admin/users/{user}.patch');

        $this->assertNotNull($operation, 'PATCH /v1/admin/users/{user} is missing from the OpenAPI document');
        foreach (['200', '401', '403', '404', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertSame('#/components/schemas/UpdateUserRequest', $operation['requestBody']['content']['application/json']['schema']['$ref']);
        $this->assertEqualsCanonicalizing(['role', 'is_active'], array_keys($docs->json('components.schemas.UpdateUserRequest.properties')));
        $this->assertSame('#/components/schemas/AdminUserResource', $operation['responses']['200']['content']['application/json']['schema']['properties']['data']['$ref']);
    }
}
