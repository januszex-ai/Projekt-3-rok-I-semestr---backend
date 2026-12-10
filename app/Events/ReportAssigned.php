<?php

namespace App\Events;

use App\Models\Report;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A report was assigned or re-assigned to a staff member (AssignReport). Dispatched only after
 * the DB transaction commits, so listeners never see a rolled-back assignment.
 */
class ReportAssigned implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Report $report,
        public readonly User $assignee,
        public readonly ?int $previousAssigneeId,
        public readonly ?User $actor,
    ) {}
}
