<?php

namespace App\Events;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A report changed status (ChangeReportStatus). Dispatched only after the DB transaction commits,
 * so listeners (follower notifications, B050/B051) never see a rolled-back change.
 */
class ReportStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Report $report,
        public readonly ReportStatus $oldStatus,
        public readonly ReportStatus $newStatus,
        public readonly ?User $actor,
        public readonly ?string $reason = null,
    ) {}
}
