<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\ListStaffReportsRequest;
use App\Http\Resources\StaffReportResource;
use App\Models\Report;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReportController extends Controller
{
    /**
     * List reports for staff.
     *
     * All reports in every status (officers and admins), 25 per page, newest first by default.
     * Filters combine with AND; `assigned_to=me` keeps only reports assigned to the signed-in officer.
     *
     * @throws AuthorizationException 403 for residents and inactive accounts (`role:officer,admin` middleware)
     */
    public function index(ListStaffReportsRequest $request): AnonymousResourceCollection
    {
        $statuses = $request->statuses();
        $categoryIds = $request->categoryIds();
        $from = $request->fromDate();
        $to = $request->toDate();
        [$sortColumn, $sortDirection] = $request->sort();

        $reports = Report::query()
            ->when($statuses !== [], fn ($query) => $query->whereIn('status', $statuses))
            ->when($categoryIds !== [], fn ($query) => $query->whereIn('category_id', $categoryIds))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to))
            ->when($request->onlyAssignedToMe(), fn ($query) => $query->where('assigned_to_id', $request->user()?->id))
            ->with(['category', 'author:id,name,email', 'assignee:id,name'])
            ->withCount('upvoters as upvotes_count')
            ->orderBy($sortColumn, $sortDirection)
            ->orderByDesc('id')
            ->paginate((int) config('menel.staff_reports_per_page'))
            ->withQueryString();

        return StaffReportResource::collection($reports);
    }
}
