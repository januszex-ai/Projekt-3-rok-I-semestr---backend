<?php

namespace Tests\Feature\Api\V1\Staff;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Events\ReportAssigned;
use App\Events\ReportStatusChanged;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportAssignTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private User $assignee;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ReportStatusChanged::class, ReportAssigned::class]);
        $this->officer = User::factory()->officer()->create();
        $this->assignee = User::factory()->officer()->create();
    }

    private function url(Report $report): string
    {
        return "/api/v1/staff/reports/{$report->id}/assign";
    }

    public function test_assigning_an_accepted_report_sets_the_assignee_and_status_assigned(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->actingAs($this->officer)
            ->postJson($this->url($report), ['assigned_to_id' => $this->assignee->id])
            ->assertOk()
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.assignee', ['id' => $this->assignee->id, 'name' => $this->assignee->name])
            ->assertJsonStructure(['data' => ['id', 'status', 'author' => ['id', 'name', 'email'], 'assignee', 'upvotes_count']]);

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'assigned', 'assigned_to_id' => $this->assignee->id]);
        $this->assertDatabaseHas('report_status_changes', [
            'report_id' => $report->id,
            'old_status' => 'accepted',
            'new_status' => 'assigned',
            'actor_id' => $this->officer->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::ReportStatusChanged->value,
            'subject_type' => 'report',
            'subject_id' => $report->id,
            'actor_id' => $this->officer->id,
        ]);
        $assignment = AuditLog::query()->where('action', AuditAction::ReportAssigned)->sole();
        $this->assertSame($report->id, $assignment->subject_id);
        $this->assertSame($this->officer->id, $assignment->actor_id);
        $this->assertSame(['assigned_to_id' => null], $assignment->old_values);
        $this->assertSame(['assigned_to_id' => $this->assignee->id], $assignment->new_values);

        Event::assertDispatched(ReportStatusChanged::class, fn (ReportStatusChanged $event): bool => $event->report->is($report)
            && $event->oldStatus === ReportStatus::Accepted
            && $event->newStatus === ReportStatus::Assigned);
        Event::assertDispatched(ReportAssigned::class, fn (ReportAssigned $event): bool => $event->report->is($report)
            && $event->assignee->is($this->assignee)
            && $event->previousAssigneeId === null
            && $event->actor?->is($this->officer) === true);
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function reassignableStatuses(): array
    {
        return [
            'assigned' => [ReportStatus::Assigned],
            'in_progress' => [ReportStatus::InProgress],
        ];
    }

    #[DataProvider('reassignableStatuses')]
    public function test_reassigning_changes_only_the_assignee_and_keeps_the_status(ReportStatus $status): void
    {
        $previous = User::factory()->officer()->create();
        $report = Report::factory()->assignedTo($previous)->create(['status' => $status]);

        $this->actingAs($this->officer)
            ->postJson($this->url($report), ['assigned_to_id' => $this->assignee->id])
            ->assertOk()
            ->assertJsonPath('data.status', $status->value)
            ->assertJsonPath('data.assignee.id', $this->assignee->id);

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => $status->value, 'assigned_to_id' => $this->assignee->id]);
        $this->assertDatabaseCount('report_status_changes', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditAction::ReportStatusChanged->value]);
        $assignment = AuditLog::query()->where('action', AuditAction::ReportAssigned)->sole();
        $this->assertSame(['assigned_to_id' => $previous->id], $assignment->old_values);
        $this->assertSame(['assigned_to_id' => $this->assignee->id], $assignment->new_values);

        Event::assertNotDispatched(ReportStatusChanged::class);
        Event::assertDispatched(ReportAssigned::class, fn (ReportAssigned $event): bool => $event->report->is($report)
            && $event->assignee->is($this->assignee)
            && $event->previousAssigneeId === $previous->id);
    }

    public function test_report_can_be_assigned_to_an_admin_and_by_an_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->actingAs($admin)
            ->postJson($this->url($report), ['assigned_to_id' => $admin->id])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $admin->id);
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function unassignableStatuses(): array
    {
        return [
            'submitted' => [ReportStatus::Submitted],
            'resolved' => [ReportStatus::Resolved],
            'rejected' => [ReportStatus::Rejected],
        ];
    }

    #[DataProvider('unassignableStatuses')]
    public function test_report_in_wrong_status_cannot_be_assigned(ReportStatus $status): void
    {
        $report = Report::factory()->withStatus($status)->create();

        $this->actingAs($this->officer)
            ->postJson($this->url($report), ['assigned_to_id' => $this->assignee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => $status->value, 'assigned_to_id' => null]);
        $this->assertDatabaseCount('audit_logs', 0);
        Event::assertNotDispatched(ReportAssigned::class);
    }

    public function test_reassigning_to_the_current_assignee_is_rejected(): void
    {
        $report = Report::factory()->assignedTo($this->assignee)->create();

        $this->actingAs($this->officer)
            ->postJson($this->url($report), ['assigned_to_id' => $this->assignee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assigned_to_id');

        $this->assertDatabaseCount('audit_logs', 0);
        Event::assertNotDispatched(ReportAssigned::class);
    }

    /**
     * @return array<string, array{callable(): mixed}>
     */
    public static function invalidAssignees(): array
    {
        return [
            'resident' => [fn () => User::factory()->create()->id],
            'inactive officer' => [fn () => User::factory()->officer()->inactive()->create()->id],
            'inactive admin' => [fn () => User::factory()->admin()->inactive()->create()->id],
            'unknown user' => [fn () => 999999],
            'missing' => [fn () => null],
            'not an integer' => [fn () => 'abc'],
        ];
    }

    /**
     * @param  callable(): mixed  $assignee
     */
    #[DataProvider('invalidAssignees')]
    public function test_assignee_must_be_an_active_officer_or_admin(callable $assignee): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->actingAs($this->officer)
            ->postJson($this->url($report), ['assigned_to_id' => $assignee()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assigned_to_id');

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'accepted', 'assigned_to_id' => null]);
        $this->assertDatabaseCount('report_status_changes', 0);
        Event::assertNotDispatched(ReportAssigned::class);
    }

    public function test_resident_is_forbidden(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->actingAs($report->author)
            ->postJson($this->url($report), ['assigned_to_id' => $this->assignee->id])
            ->assertForbidden();

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'accepted', 'assigned_to_id' => null]);
        Event::assertNotDispatched(ReportAssigned::class);
    }

    public function test_inactive_officer_is_forbidden(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->actingAs(User::factory()->officer()->inactive()->create())
            ->postJson($this->url($report), ['assigned_to_id' => $this->assignee->id])
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->postJson($this->url($report), ['assigned_to_id' => $this->assignee->id])->assertUnauthorized();
    }

    public function test_unknown_report_is_not_found(): void
    {
        $this->actingAs($this->officer)
            ->postJson('/api/v1/staff/reports/999999/assign', ['assigned_to_id' => $this->assignee->id])
            ->assertNotFound();
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/staff/reports/{report}/assign.post');

        $this->assertNotNull($operation, 'POST /v1/staff/reports/{report}/assign is missing from the OpenAPI document');
        foreach (['200', '401', '403', '404', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertSame(['assigned_to_id'], $docs->json('components.schemas.AssignReportRequest.required'));
    }
}
