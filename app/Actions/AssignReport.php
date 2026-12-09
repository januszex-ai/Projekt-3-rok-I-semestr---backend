<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Events\ReportAssigned;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assigns a report to a staff member (B044, CLAUDE.md section 6).
 *
 * - `accepted`: the status moves to `assigned` through ChangeReportStatus (history row, audit entry,
 *   ReportStatusChanged) and `assigned_to_id` is set, both in one transaction.
 * - `assigned` / `in_progress` (re-assignment): only `assigned_to_id` changes; no status change, no history row.
 *
 * Every assignment writes a `report.assigned` audit entry and dispatches ReportAssigned after the commit.
 * The caller must pass an active officer or admin as the assignee (validated by AssignReportRequest).
 */
class AssignReport
{
    /** Statuses in which an existing assignment can be changed without a status change. */
    public const REASSIGNABLE = [ReportStatus::Assigned, ReportStatus::InProgress];

    public function __construct(
        private readonly ChangeReportStatus $changeStatus,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws ValidationException 422 on `status` when the report is not `accepted`, `assigned` or `in_progress`;
     *                             on `assigned_to_id` when the report is already assigned to that user
     */
    public function handle(Report $report, User $assignee, ?User $actor): Report
    {
        return DB::transaction(function () use ($report, $assignee, $actor): Report {
            // Re-read under a row lock: concurrent assignments of the same report are applied one after another.
            $locked = Report::query()->lockForUpdate()->findOrFail($report->getKey());
            $previousAssigneeId = $locked->assigned_to_id;

            if ($locked->status === ReportStatus::Accepted) {
                $locked = $this->changeStatus->handle($locked, ReportStatus::Assigned, $actor);
            } elseif (! in_array($locked->status, self::REASSIGNABLE, true)) {
                throw ValidationException::withMessages([
                    'status' => "A report in status {$locked->status->value} cannot be assigned.",
                ]);
            } elseif ($previousAssigneeId === $assignee->getKey()) {
                throw ValidationException::withMessages([
                    'assigned_to_id' => 'The report is already assigned to this user.',
                ]);
            }

            $locked->assignee()->associate($assignee);
            $locked->save();

            $this->audit->log(
                AuditAction::ReportAssigned,
                $locked,
                ['assigned_to_id' => $previousAssigneeId],
                ['assigned_to_id' => $assignee->getKey()],
                $actor,
            );

            ReportAssigned::dispatch($locked, $assignee, $previousAssigneeId, $actor);

            return $locked;
        });
    }
}
