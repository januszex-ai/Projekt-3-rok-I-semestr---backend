<?php

namespace App\Events;

use App\Models\Report;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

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
