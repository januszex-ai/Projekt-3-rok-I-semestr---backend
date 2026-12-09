<?php

namespace Tests\Feature\Actions;

use App\Actions\AssignReport;
use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Events\ReportAssigned;
use App\Events\ReportStatusChanged;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class AssignReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_change_and_assignment_are_rolled_back_together(): void
    {
        Event::fake([ReportStatusChanged::class, ReportAssigned::class]);
        $officer = User::factory()->officer()->create();
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        // Fail on the last write of the transaction (the assignment audit entry).
        AuditLog::creating(function (AuditLog $log): void {
            if ($log->action === AuditAction::ReportAssigned) {
                throw new RuntimeException('Simulated failure.');
            }
        });

        try {
            $this->app->make(AssignReport::class)->handle($report, $officer, $officer);
            $this->fail('The simulated failure was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated failure.', $e->getMessage());
        }

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'accepted', 'assigned_to_id' => null]);
        $this->assertDatabaseCount('report_status_changes', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        Event::assertNotDispatched(ReportStatusChanged::class);
        Event::assertNotDispatched(ReportAssigned::class);
    }
}
