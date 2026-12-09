<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\SubmitReport;
use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListReportsRequest;
use App\Http\Requests\NearbyReportsRequest;
use App\Http\Requests\StoreReportRequest;
use App\Http\Resources\NearbyReportResource;
use App\Http\Resources\ReportMarkerResource;
use App\Http\Resources\ReportResource;
use App\Models\Report;
use App\Models\User;
use App\ValueObjects\Point;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    /**
     * List public reports in the visible map area.
     *
     * Public map markers inside `bbox`, newest first. Rejected reports are never returned;
     * resolved ones only when requested in `status[]`. Not paginated: capped at 500 markers.
     *
     * @unauthenticated
     */
    public function index(ListReportsRequest $request): AnonymousResourceCollection
    {
        $bbox = $request->bbox();
        $categoryIds = $request->categoryIds();
        $from = $request->fromDate();
        $to = $request->toDate();

        $reports = Report::query()
            ->withinBbox($bbox['min_lat'], $bbox['min_lng'], $bbox['max_lat'], $bbox['max_lng'])
            ->whereIn('status', $request->statuses())
            ->when($categoryIds !== [], fn ($query) => $query->whereIn('category_id', $categoryIds))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to))
            ->with('category:id,slug,icon')
            ->withCount('upvoters as upvotes_count')
            ->latest()
            ->orderByDesc('id')
            ->limit((int) config('menel.map_marker_limit'))
            ->get();

        return ReportMarkerResource::collection($reports);
    }

    /**
     * Find possible duplicates.
     *
     * Open reports (`submitted`, `accepted`, `assigned`, `in_progress`) of the given category within
     * `radius` metres of the point, nearest first, at most 5. Used by the report wizard before submitting.
     *
     * @unauthenticated
     */
    public function nearby(NearbyReportsRequest $request): AnonymousResourceCollection
    {
        $point = $request->point();

        $reports = Report::query()
            ->nearby($point, $request->radius())
            ->withDistanceFrom($point)
            ->where('category_id', $request->integer('category_id'))
            ->whereIn('status', ReportStatus::open())
            ->with('category')
            ->orderBy('distance_m')
            ->orderBy('id')
            ->limit((int) config('menel.nearby.limit'))
            ->get();

        return NearbyReportResource::collection($reports);
    }

    /**
     * Show public report details.
     *
     * Everything a guest may see about one report, including its status history (oldest first,
     * without staff data). Rejected reports respond 404.
     *
     * @unauthenticated
     */
    public function show(Request $request, Report $report): ReportResource
    {
        if (Gate::denies('view', $report)) {
            abort(404);
        }

        // Public route (no `auth`): statefulApi() still starts the SPA session, so the default `web`
        // guard returns the signed-in user, or null for guests.
        /** @var User|null $viewer */
        $viewer = $request->user();

        return new ReportResource($report->load(['category', 'photos', 'statusChanges'])->loadUpvoteState($viewer)->loadFollowState($viewer));
    }

    /**
     * Submit a report.
     *
     * Creates a report in status `submitted` for the signed-in user (author), with the first
     * status-history entry. Requires an active account (inactive → 403).
     *
     * Photos are optional: send `multipart/form-data` with up to 3 files in `photos[]` (jpg, png or webp,
     * max 5 MB each). Every photo is re-encoded to JPEG, which removes EXIF metadata including the GPS position.
     */
    public function store(StoreReportRequest $request, SubmitReport $submitReport): JsonResponse
    {
        /** @var User $author */
        $author = $request->user();

        $report = $submitReport->handle(
            $author,
            $request->integer('category_id'),
            new Point($request->float('lat'), $request->float('lng')),
            $request->string('description')->toString(),
            $request->photos(),
        );

        return (new ReportResource($report->load(['category', 'photos', 'statusChanges'])->loadUpvoteState($author)->loadFollowState($author)))
            ->response()
            ->setStatusCode(201);
    }
}
