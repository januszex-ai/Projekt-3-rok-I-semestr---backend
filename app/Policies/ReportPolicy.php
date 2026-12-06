<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\Response;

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

    /**
     * Any signed-in user with an active account (residents and staff) may submit a report.
     */
    public function create(User $user): Response
    {
        return $user->is_active
            ? Response::allow()
            : Response::deny('Your account is inactive.');
    }
}
