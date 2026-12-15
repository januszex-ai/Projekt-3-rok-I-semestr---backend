<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReportPolicy
{
    public function view(?User $user, Report $report): bool
    {
        return $report->status !== ReportStatus::Rejected;
    }

    public function upvote(User $user, Report $report): Response
    {
        return $report->status === ReportStatus::Rejected
            ? Response::denyAsNotFound()
            : Response::allow();
    }

    public function follow(User $user, Report $report): Response
    {
        return $report->status === ReportStatus::Rejected
            ? Response::denyAsNotFound()
            : Response::allow();
    }

    public function create(User $user): Response
    {
        return $user->is_active
            ? Response::allow()
            : Response::deny('Your account is inactive.');
    }
}
