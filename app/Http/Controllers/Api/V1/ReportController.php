<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListReportsRequest;
use App\Http\Resources\ReportMarkerResource;
use App\Http\Resources\ReportResource;
use App\Models\Report;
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
            ->latest()
            ->orderByDesc('id')
            ->limit((int) config('menel.map_marker_limit'))
            ->get();

        return ReportMarkerResource::collection($reports);
    }

    /**
     * Show public report details.
     *
     * Everything a guest may see about one report. Rejected reports respond 404.
     *
     * @unauthenticated
     */
    public function show(Report $report): ReportResource
    {
        if (Gate::denies('view', $report)) {
            abort(404);
        }

        return new ReportResource($report->load('category'));
    }
}
