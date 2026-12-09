<?php

namespace Tests\Feature\Api\V1\Staff;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportStatusUpdateTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ReportStatusChanged::class]);
        $this->officer = User::factory()->officer()->create();
    }

    private function url(Report $report): string
    {
        return "/api/v1/staff/reports/{$report->id}/status";
    }

    /**
     * @return array<string, array{ReportStatus, ReportStatus, string|null}>
     */
    public static function allowedTransitions(): array
    {
        return [
            'submitted → accepted' => [ReportStatus::Submitted, ReportStatus::Accepted, null],
            'submitted → rejected' => [ReportStatus::Submitted, ReportStatus::Rejected, 'Duplicate of report #12.'],
            'accepted → rejected' => [ReportStatus::Accepted, ReportStatus::Rejected, 'Not the city\'s property.'],
            'assigned → in_progress' => [ReportStatus::Assigned, ReportStatus::InProgress, null],
        ];
    }

    #[DataProvider('allowedTransitions')]
    public function test_staff_can_make_every_allowed_transition(ReportStatus $from, ReportStatus $to, ?string $reason): void
    {
        $report = Report::factory()->withStatus($from)->create();

        $this->actingAs($this->officer)
            ->patchJson($this->url($report), array_filter(['status' => $to->value, 'reason' => $reason]))
            ->assertOk()
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.status', $to->value)
            ->assertJsonPath('data.rejection_reason', $reason)
            ->assertJsonStructure(['data' => ['id', 'status', 'author' => ['id', 'name', 'email'], 'assignee', 'upvotes_count', 'rejection_reason']]);

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => $to->value, 'rejection_reason' => $reason]);
        $this->assertDatabaseHas('report_status_changes', [
            'report_id' => $report->id,
            'old_status' => $from->value,
            'new_status' => $to->value,
            'actor_id' => $this->officer->id,
            'reason' => $reason,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::ReportStatusChanged->value,
            'subject_type' => 'report',
            'subject_id' => $report->id,
            'actor_id' => $this->officer->id,
        ]);
        Event::assertDispatched(ReportStatusChanged::class, fn (ReportStatusChanged $event): bool => $event->report->is($report)
            && $event->oldStatus === $from
            && $event->newStatus === $to
            && $event->actor?->is($this->officer) === true);
    }

    public function test_admin_can_change_status(): void
    {
        $report = Report::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->patchJson($this->url($report), ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
    }

    public function test_assignee_and_any_other_officer_can_start_work(): void
    {
        $assignee = User::factory()->officer()->create();
        $mine = Report::factory()->assignedTo($assignee)->create();
        $theirs = Report::factory()->assignedTo($assignee)->create();

        $this->actingAs($assignee)->patchJson($this->url($mine), ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $assignee->id);
        $this->actingAs($this->officer)->patchJson($this->url($theirs), ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.assignee.id', $assignee->id);
    }

    /**
     * @return array<string, array{ReportStatus, ReportStatus}>
     */
    public static function invalidTransitions(): array
    {
        return [
            'submitted → in_progress' => [ReportStatus::Submitted, ReportStatus::InProgress],
            'accepted → accepted' => [ReportStatus::Accepted, ReportStatus::Accepted],
            'accepted → in_progress' => [ReportStatus::Accepted, ReportStatus::InProgress],
            'assigned → accepted' => [ReportStatus::Assigned, ReportStatus::Accepted],
            'assigned → rejected' => [ReportStatus::Assigned, ReportStatus::Rejected],
            'in_progress → accepted' => [ReportStatus::InProgress, ReportStatus::Accepted],
            'in_progress → rejected' => [ReportStatus::InProgress, ReportStatus::Rejected],
            'resolved → accepted' => [ReportStatus::Resolved, ReportStatus::Accepted],
            'rejected → accepted' => [ReportStatus::Rejected, ReportStatus::Accepted],
            'rejected → rejected' => [ReportStatus::Rejected, ReportStatus::Rejected],
        ];
    }

    #[DataProvider('invalidTransitions')]
    public function test_invalid_transition_is_rejected(ReportStatus $from, ReportStatus $to): void
    {
        $report = Report::factory()->withStatus($from)->create();
        $payload = ['status' => $to->value] + ($to === ReportStatus::Rejected ? ['reason' => 'Some reason.'] : []);

        $this->actingAs($this->officer)
            ->patchJson($this->url($report), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => "The report status cannot change from {$from->value} to {$to->value}."]);

        $this->assertSame($from, $report->fresh()?->status);
        $this->assertSame(0, $report->statusChanges()->count());
        $this->assertSame(0, AuditLog::query()->count());
        Event::assertNotDispatched(ReportStatusChanged::class);
    }

    /**
     * @return array<string, array{ReportStatus, string, string}>
     */
    public static function statusesOfOtherEndpoints(): array
    {
        return [
            'assigned (B044)' => [ReportStatus::Accepted, 'assigned', '/assign'],
            'resolved (B047)' => [ReportStatus::InProgress, 'resolved', '/resolve'],
            'back to submitted' => [ReportStatus::Accepted, 'submitted', 'cannot go back'],
        ];
    }

    #[DataProvider('statusesOfOtherEndpoints')]
    public function test_statuses_owned_by_other_endpoints_cannot_be_set_here(ReportStatus $from, string $to, string $hint): void
    {
        $report = Report::factory()->withStatus($from)->create();

        $response = $this->actingAs($this->officer)
            ->patchJson($this->url($report), ['status' => $to])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertStringContainsString($hint, (string) $response->json('errors.status.0'));
        $this->assertSame($from, $report->fresh()?->status);
        Event::assertNotDispatched(ReportStatusChanged::class);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missingReasons(): array
    {
        return ['missing' => [null], 'empty' => [''], 'whitespace' => ['   ']];
    }

    #[DataProvider('missingReasons')]
    public function test_reject_without_reason_is_rejected(mixed $reason): void
    {
        $report = Report::factory()->create();

        $this->actingAs($this->officer)
            ->patchJson($this->url($report), array_filter(['status' => 'rejected', 'reason' => $reason], fn ($value) => $value !== null))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertSame(ReportStatus::Submitted, $report->fresh()?->status);
        Event::assertNotDispatched(ReportStatusChanged::class);
    }

    public function test_reason_is_trimmed_and_limited_to_1000_characters(): void
    {
        $report = Report::factory()->create();

        $this->actingAs($this->officer)
            ->patchJson($this->url($report), ['status' => 'rejected', 'reason' => Str::repeat('a', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->officer)
            ->patchJson($this->url($report), ['status' => 'rejected', 'reason' => '  '.Str::repeat('a', 1000).'  '])
            ->assertOk()
            ->assertJsonPath('data.rejection_reason', Str::repeat('a', 1000));
    }

    public function test_reason_is_only_allowed_for_rejection(): void
    {
        $report = Report::factory()->create();

        $this->actingAs($this->officer)
            ->patchJson($this->url($report), ['status' => 'accepted', 'reason' => 'Looks valid.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertSame(ReportStatus::Submitted, $report->fresh()?->status);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidStatuses(): array
    {
        return ['missing' => [null], 'unknown' => ['closed'], 'not a string' => [['accepted']]];
    }

    #[DataProvider('invalidStatuses')]
    public function test_status_is_validated(mixed $status): void
    {
        $report = Report::factory()->create();

        $this->actingAs($this->officer)
            ->patchJson($this->url($report), ['status' => $status])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_resident_is_forbidden(): void
    {
        $report = Report::factory()->create();

        $this->actingAs($report->author)
            ->patchJson($this->url($report), ['status' => 'accepted'])
            ->assertForbidden();

        $this->assertSame(ReportStatus::Submitted, $report->fresh()?->status);
        Event::assertNotDispatched(ReportStatusChanged::class);
    }

    public function test_inactive_officer_is_forbidden(): void
    {
        $report = Report::factory()->create();

        $this->actingAs(User::factory()->officer()->inactive()->create())
            ->patchJson($this->url($report), ['status' => 'accepted'])
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $report = Report::factory()->create();

        $this->patchJson($this->url($report), ['status' => 'accepted'])->assertUnauthorized();
    }

    public function test_unknown_report_is_not_found(): void
    {
        $this->actingAs($this->officer)
            ->patchJson('/api/v1/staff/reports/999999/status', ['status' => 'accepted'])
            ->assertNotFound();
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/staff/reports/{report}/status.patch');

        $this->assertNotNull($operation, 'PATCH /v1/staff/reports/{report}/status is missing from the OpenAPI document');
        foreach (['200', '401', '403', '404', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertSame(['status'], $docs->json('components.schemas.UpdateReportStatusRequest.required'));
        $this->assertArrayHasKey('reason', $docs->json('components.schemas.UpdateReportStatusRequest.properties'));
    }
}
