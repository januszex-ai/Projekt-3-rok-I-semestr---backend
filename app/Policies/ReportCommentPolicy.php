<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReportCommentPolicy
{
    public function viewAny(?User $user, Report $report): Response
    {
        if ($report->status !== ReportStatus::Rejected || $user?->isStaff()) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function create(User $user, Report $report): Response
    {
        return $user->isStaff()
            ? Response::allow()
            : Response::deny('Only city staff can post official comments.');
    }
}
