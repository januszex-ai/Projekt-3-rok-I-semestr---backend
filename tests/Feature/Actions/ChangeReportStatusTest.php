<?php

namespace Tests\Feature\Actions;

use App\Actions\ChangeReportStatus;
use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ChangeReportStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->officer = User::factory()->officer()->create();
    }

    private function action(): ChangeReportStatus
    {
        return $this->app->make(ChangeReportStatus::class);
    }

    /**
     * Every pair of statuses with the expected result, derived from the lifecycle in CLAUDE.md section 6.
     *
     * @return array<string, array{ReportStatus, ReportStatus, bool}>
     */
    public static function transitions(): array
    {
        $allowed = [
            'submitted>accepted', 'submitted>rejected',
            'accepted>assigned', 'accepted>rejected',
            'assigned>in_progress',
            'in_progress>resolved',
        ];

        $cases = [];
        foreach (ReportStatus::cases() as $from) {
            foreach (ReportStatus::cases() as $to) {
                $key = "{$from->value}>{$to->value}";
                $cases[$key] = [$from, $to, in_array($key, $allowed, true)];
            }
        }

        return $cases;
    }

    #[DataProvider('transitions')]
    public function test_transition_table_is_enforced(ReportStatus $from, ReportStatus $to, bool $allowed): void
    {
        Event::fake([ReportStatusChanged::class]);
        $report = Report::factory()->withStatus($from)->create();

        try {
            $this->action()->handle($report, $to, $this->officer, 'Duplicate of another report.');
            $this->assertTrue($allowed, "{$from->value} → {$to->value} should have been rejected");
            $this->assertSame($to, $report->fresh()?->status);
        } catch (ValidationException $e) {
            $this->assertFalse($allowed, "{$from->value} → {$to->value} should be allowed");
            $this->assertArrayHasKey('status', $e->errors());
            $this->assertSame($from, $report->fresh()?->status);
            $this->assertSame(0, $report->statusChanges()->count());
            $this->assertSame(0, AuditLog::query()->count());
            Event::assertNotDispatched(ReportStatusChanged::class);
        }
    }

    public function test_change_writes_history_audit_log_and_dispatches_event(): void
    {
        Event::fake([ReportStatusChanged::class]);
        $report = Report::factory()->create();

        $result = $this->action()->handle($report, ReportStatus::Accepted, $this->officer);

        $this->assertSame(ReportStatus::Accepted, $result->status);
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'accepted']);
        $this->assertDatabaseHas('report_status_changes', [
            'report_id' => $report->id,
            'old_status' => 'submitted',
            'new_status' => 'accepted',
            'actor_id' => $this->officer->id,
            'reason' => null,
        ]);

        $log = AuditLog::query()->sole();
        $this->assertSame(AuditAction::ReportStatusChanged, $log->action);
        $this->assertSame('report', $log->subject_type);
        $this->assertSame($report->id, $log->subject_id);
        $this->assertSame($this->officer->id, $log->actor_id);
        $this->assertSame(['status' => 'submitted'], $log->old_values);
        $this->assertSame(['status' => 'accepted'], $log->new_values);

        Event::assertDispatched(ReportStatusChanged::class, fn (ReportStatusChanged $event): bool => $event->report->is($report)
            && $event->oldStatus === ReportStatus::Submitted
            && $event->newStatus === ReportStatus::Accepted
            && $event->actor?->is($this->officer) === true
            && $event->reason === null);
        Event::assertDispatchedTimes(ReportStatusChanged::class, 1);
    }

    public function test_rejection_stores_the_reason(): void
    {
        Event::fake([ReportStatusChanged::class]);
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->action()->handle($report, ReportStatus::Rejected, $this->officer, '  Not in Legnica.  ');

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'rejected', 'rejection_reason' => 'Not in Legnica.']);
        $this->assertDatabaseHas('report_status_changes', ['report_id' => $report->id, 'new_status' => 'rejected', 'reason' => 'Not in Legnica.']);
        $this->assertEquals(['status' => 'rejected', 'reason' => 'Not in Legnica.'], AuditLog::query()->sole()->new_values); // MySQL JSON reorders keys
        Event::assertDispatched(ReportStatusChanged::class, fn (ReportStatusChanged $event): bool => $event->reason === 'Not in Legnica.');
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function blankReasons(): array
    {
        return ['null' => [null], 'empty' => [''], 'whitespace' => ['   ']];
    }

    #[DataProvider('blankReasons')]
    public function test_rejection_without_reason_fails(?string $reason): void
    {
        $report = Report::factory()->create();

        try {
            $this->action()->handle($report, ReportStatus::Rejected, $this->officer, $reason);
            $this->fail('A rejection without a reason must fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $this->assertSame(ReportStatus::Submitted, $report->fresh()?->status);
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_resolving_sets_resolved_at(): void
    {
        Event::fake([ReportStatusChanged::class]);
        $this->freezeSecond();
        $report = Report::factory()->withStatus(ReportStatus::InProgress)->create();

        $this->action()->handle($report, ReportStatus::Resolved, $this->officer);

        $this->assertTrue(now()->equalTo($report->fresh()?->resolved_at));
    }

    public function test_status_is_checked_against_the_database_not_the_stale_model(): void
    {
        $report = Report::factory()->create();
        $stale = Report::query()->findOrFail($report->id);
        $this->action()->handle($report, ReportStatus::Rejected, $this->officer, 'Spam.');

        // $stale still says `submitted`, but the report is already rejected (final).
        $this->expectException(ValidationException::class);
        $this->action()->handle($stale, ReportStatus::Accepted, $this->officer);
    }

    public function test_everything_is_rolled_back_and_no_event_is_sent_when_the_transaction_fails(): void
    {
        $dispatched = [];
        Event::listen(ReportStatusChanged::class, function (ReportStatusChanged $event) use (&$dispatched): void {
            $dispatched[] = $event;
        });
        $report = Report::factory()->create();

        try {
            DB::transaction(function () use ($report): void {
                $this->action()->handle($report, ReportStatus::Accepted, $this->officer);

                throw new RuntimeException('Failure after the status change.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(ReportStatus::Submitted, $report->fresh()?->status);
        $this->assertSame(0, $report->statusChanges()->count());
        $this->assertSame(0, AuditLog::query()->count());
        $this->assertSame([], $dispatched);
    }

    public function test_event_is_dispatched_only_after_commit(): void
    {
        $dispatched = 0;
        Event::listen(ReportStatusChanged::class, function () use (&$dispatched): void {
            $dispatched++;
        });
        $report = Report::factory()->create();

        DB::transaction(function () use ($report, &$dispatched): void {
            $this->action()->handle($report, ReportStatus::Accepted, $this->officer);

            $this->assertSame(0, $dispatched, 'The event must wait for the outer transaction to commit.');
        });

        $this->assertSame(1, $dispatched);
    }
}
