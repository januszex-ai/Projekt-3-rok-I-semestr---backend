<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way to change a report's status (CLAUDE.md section 6), used by B027, B044 and B047.
 *
 * In one transaction it validates the transition against ReportStatus::canTransitionTo(), updates the
 * report, adds a `report_status_changes` row and an audit log entry. ReportStatusChanged is dispatched
 * after the commit.
 */
class ChangeReportStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  string|null  $reason  required when rejecting; stored as `rejection_reason` and in the history row
     *
     * @throws ValidationException 422 on `status` for a transition not in the table, on `reason` for a rejection without one
     */
    public function handle(Report $report, ReportStatus $newStatus, ?User $actor, ?string $reason = null): Report
    {
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        if ($newStatus === ReportStatus::Rejected && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'A reason is required to reject a report.']);
        }

        return DB::transaction(function () use ($report, $newStatus, $actor, $reason): Report {
            // Re-read under a row lock: two officers changing the same report at once must not both pass the check.
            $locked = Report::query()->lockForUpdate()->findOrFail($report->getKey());
            $oldStatus = $locked->status;

            if (! $oldStatus->canTransitionTo($newStatus)) {
                throw ValidationException::withMessages([
                    'status' => "The report status cannot change from {$oldStatus->value} to {$newStatus->value}.",
                ]);
            }

            $locked->status = $newStatus;

            if ($newStatus === ReportStatus::Rejected) {
                $locked->rejection_reason = $reason;
            }

            if ($newStatus === ReportStatus::Resolved) {
                $locked->resolved_at = now();
            }

            $locked->save();

            $locked->statusChanges()->create([
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'actor_id' => $actor?->getKey(),
                'reason' => $reason,
            ]);

            $this->audit->log(
                AuditAction::ReportStatusChanged,
                $locked,
                ['status' => $oldStatus->value],
                array_filter(['status' => $newStatus->value, 'reason' => $reason], fn (?string $value): bool => $value !== null),
                $actor,
            );

            ReportStatusChanged::dispatch($locked, $oldStatus, $newStatus, $actor, $reason);

            return $locked;
        });
    }
}
