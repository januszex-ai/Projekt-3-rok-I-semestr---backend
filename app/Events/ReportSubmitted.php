<?php

namespace App\Events;

use App\Models\Report;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A resident submitted a new report (SubmitReport). Dispatched only after the DB transaction commits,
 * so listeners never see a report that was rolled back (e.g. because a photo could not be stored).
 */
class ReportSubmitted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Report $report,
    ) {}
}
