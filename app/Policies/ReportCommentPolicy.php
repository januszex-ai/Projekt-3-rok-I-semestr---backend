<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Official comments: everyone may read them on public reports; only staff may write them.
 * Called as Gate::authorize('viewAny'|'create', [ReportComment::class, $report]).
 */
class ReportCommentPolicy
{
    /**
     * Rejected reports are not public: their comments respond 404 for guests and residents
     * (like GET /reports/{report}); staff still see them.
     */
    public function viewAny(?User $user, Report $report): Response
    {
        if ($report->status !== ReportStatus::Rejected || $user?->isStaff()) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    /**
     * Officers and admins (active accounts; the `active` middleware answers 403 for inactive ones).
     */
    public function create(User $user, Report $report): Response
    {
        return $user->isStaff()
            ? Response::allow()
            : Response::deny('Only city staff can post official comments.');
    }
}
