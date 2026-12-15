<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Actions\ChangeReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\UpdateReportStatusRequest;
use App\Http\Resources\StaffReportResource;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ReportStatusController extends Controller
{
    /**
     * Change a report's status.
     *
     * Allowed here: `submitted` → `accepted`, `submitted`/`accepted` → `rejected` (with `reason`),
     * `assigned` → `in_progress` (any officer or admin, including the assignee). Assigning (B044) and
     * resolving (B047) have their own endpoints. A transition outside the lifecycle responds 422 on `status`.
     * The change is recorded in the report history and the audit log.
     *
     * @throws AuthorizationException 403 for residents and inactive accounts (`role:officer,admin` middleware)
     * @throws ValidationException 422 for an invalid transition or a rejection without `reason`
     */
    public function update(UpdateReportStatusRequest $request, Report $report, ChangeReportStatus $changeStatus): StaffReportResource
    {
        /** @var User $actor */
        $actor = $request->user();

        $report = $changeStatus->handle($report, $request->status(), $actor, $request->reason());

        $report->load(['category', 'author:id,name,email', 'assignee:id,name'])
            ->loadCount('upvoters as upvotes_count');

        return new StaffReportResource($report);
    }
}
