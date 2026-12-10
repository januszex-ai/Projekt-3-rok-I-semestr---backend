<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HeatmapRequest;
use App\Http\Resources\HeatmapPointResource;
use App\Models\Report;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HeatmapController extends Controller
{
    /**
     * Heatmap points.
     *
     * Locations of all non-rejected reports (any other status, including resolved), for the admin
     * heatmap layer. Filters combine with AND. Not paginated: at most 5000 points, newest reports first;
     * `meta.truncated` is true when more reports matched and the oldest ones were left out.
     *
     * @throws AuthorizationException 403 for officers, residents and inactive accounts (`role:admin` middleware)
     */
    public function __invoke(HeatmapRequest $request): AnonymousResourceCollection
    {
        $limit = (int) config('menel.heatmap_point_limit');
        $categoryId = $request->categoryId();
        $from = $request->fromDate();
        $to = $request->toDate();

        // One extra row tells whether the cap cut anything off, without a separate COUNT query.
        $reports = Report::query()
            ->select(['id', 'location', 'created_at'])
            ->where('status', '!=', ReportStatus::Rejected)
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to))
            ->latest()
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        $truncated = $reports->count() > $limit;

        return HeatmapPointResource::collection($reports->take($limit))->additional([
            'meta' => [
                /** Number of returned points. */
                'count' => min($reports->count(), $limit),
                /** Maximum number of points per response. */
                'limit' => $limit,
                /** True when more reports matched than `limit` (the oldest were left out). */
                'truncated' => $truncated,
            ],
        ]);
    }
}
