<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Actions\AssignReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\AssignReportRequest;
use App\Http\Resources\StaffReportResource;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ReportAssignmentController extends Controller
{
    /**
     * Assign a report to a staff member.
     *
     * `accepted` → `assigned`: sets the assignee and changes the status (recorded in the report history).
     * In `assigned` or `in_progress` the report is re-assigned: only the assignee changes, the status stays.
     * Other statuses respond 422 on `status`. Every assignment is recorded in the audit log.
     *
     * @throws AuthorizationException 403 for residents and inactive accounts (`role:officer,admin` middleware)
     * @throws ValidationException 422 for an assignee who is not an active officer/admin, the current assignee, or a report in another status
     */
    public function store(AssignReportRequest $request, Report $report, AssignReport $assignReport): StaffReportResource
    {
        /** @var User $actor */
        $actor = $request->user();

        $report = $assignReport->handle($report, $request->assignee(), $actor);

        $report->load(['category', 'author:id,name,email', 'assignee:id,name'])
            ->loadCount('upvoters as upvotes_count');

        return new StaffReportResource($report);
    }
}
