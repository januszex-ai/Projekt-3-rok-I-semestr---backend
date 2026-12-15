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

class AssignReport
{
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
