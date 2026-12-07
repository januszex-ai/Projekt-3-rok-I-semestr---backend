<?php

namespace Tests\Unit\Services;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    private function logger(): AuditLogger
    {
        return app(AuditLogger::class);
    }

    public function test_logging_an_action_creates_one_row_with_actor_and_values(): void
    {
        $officer = User::factory()->officer()->create();
        $report = Report::factory()->create();
        $this->actingAs($officer, 'web');

        $entry = $this->logger()->log(
            AuditAction::ReportStatusChanged,
            $report,
            ['status' => ReportStatus::Submitted],
            ['status' => ReportStatus::Accepted],
        );

        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', [
            'id' => $entry->id,
            'actor_id' => $officer->id,
            'action' => 'report.status_changed',
            'subject_type' => 'report',
            'subject_id' => $report->id,
        ]);

        $stored = AuditLog::query()->sole();
        $this->assertSame(AuditAction::ReportStatusChanged, $stored->action);
        $this->assertSame(['status' => 'submitted'], $stored->old_values); // enums stored as their value
        $this->assertSame(['status' => 'accepted'], $stored->new_values);
        $this->assertTrue($stored->actor->is($officer));
        $this->assertTrue($stored->subject->is($report));
        $this->assertNotNull($stored->created_at);
    }

    public function test_explicit_actor_overrides_the_signed_in_user(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs(User::factory()->create(), 'web');
        $target = User::factory()->create();

        $this->logger()->log(AuditAction::UserRoleChanged, $target, ['role' => UserRole::Resident], ['role' => UserRole::Officer], $admin);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $admin->id,
            'action' => 'user.role_changed',
            'subject_type' => 'user',
            'subject_id' => $target->id,
        ]);
    }

    public function test_actor_is_null_without_a_signed_in_user(): void
    {
        $category = Category::factory()->create();

        $this->logger()->log(AuditAction::CategoryCreated, $category, null, ['name' => $category->name]);

        $entry = AuditLog::query()->sole();
        $this->assertNull($entry->actor_id);
        $this->assertNull($entry->old_values);
        $this->assertSame('category', $entry->subject_type);
        $this->assertSame(['name' => $category->name], $entry->new_values);
    }

    public function test_request_ip_is_recorded(): void
    {
        $this->app->instance('request', Request::create('/api/v1/staff/reports/1/status', 'PATCH', server: ['REMOTE_ADDR' => '203.0.113.7']));

        $this->logger()->log(AuditAction::ReportAssigned, Report::factory()->create(), ['assigned_to_id' => null], ['assigned_to_id' => 5]);

        $this->assertSame('203.0.113.7', AuditLog::query()->sole()->ip);
    }

    public function test_entries_cannot_be_updated(): void
    {
        $entry = AuditLog::factory()->create();

        try {
            $entry->update(['ip' => '198.51.100.1']);
            $this->fail('Updating an audit entry must throw.');
        } catch (LogicException $e) {
            $this->assertSame('Audit log entries cannot be updated.', $e->getMessage());
        }

        $this->assertNotSame('198.51.100.1', $entry->fresh()?->ip);
    }

    public function test_entries_cannot_be_deleted(): void
    {
        $entry = AuditLog::factory()->create();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Audit log entries cannot be deleted.');

        try {
            $entry->delete();
        } finally {
            $this->assertDatabaseHas('audit_logs', ['id' => $entry->id]);
        }
    }

    public function test_table_has_no_updated_at_and_keeps_entries_of_deleted_users(): void
    {
        $this->assertFalse(Schema::hasColumn('audit_logs', 'updated_at'));

        $actor = User::factory()->create();
        $entry = AuditLog::factory()->create(['actor_id' => $actor->id]);
        DB::table('users')->where('id', $actor->id)->delete();

        $this->assertNull($entry->fresh()?->actor_id);
    }
}
