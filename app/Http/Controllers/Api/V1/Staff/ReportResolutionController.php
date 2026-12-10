<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Actions\ResolveReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ResolveReportRequest;
use App\Http\Resources\StaffReportResource;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ReportResolutionController extends Controller
{
    /**
     * Resolve a report with an after-fix photo.
     *
     * Only for reports `in_progress` (other statuses respond 422 on `status`). Send `multipart/form-data`
     * with the required `photo` of the fixed fault and an optional `comment`, published as an official
     * comment. Sets `resolved_at`; the change is recorded in the report history and the audit log.
     *
     * @throws AuthorizationException 403 for residents and inactive accounts (`role:officer,admin` middleware)
     * @throws ValidationException 422 for a missing or invalid photo, a too long comment, or a report not `in_progress`
     */
    public function store(ResolveReportRequest $request, Report $report, ResolveReport $resolveReport): StaffReportResource
    {
        /** @var User $actor */
        $actor = $request->user();

        $report = $resolveReport->handle($report, $actor, $request->photo(), $request->comment());

        $report->load(['category', 'author:id,name,email', 'assignee:id,name'])
            ->loadCount('upvoters as upvotes_count');

        return new StaffReportResource($report);
    }
}
