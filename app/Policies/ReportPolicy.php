<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;

class ReportPolicy
{
    /**
     * Public report details: rejected reports are not public.
     * The controller turns a denial into 404 (not 403) so the API does not confirm the report exists.
     */
    public function view(?User $user, Report $report): bool
    {
        return $report->status !== ReportStatus::Rejected;
    }
}
