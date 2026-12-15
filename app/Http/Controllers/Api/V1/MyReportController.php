<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListMyReportsRequest;
use App\Http\Resources\MyReportResource;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MyReportController extends Controller
{
    /**
     * List my reports.
     *
     * Reports submitted by the signed-in user, in every status (including `rejected`, with
     * `rejection_reason`), newest first, 15 per page.
     *
     * @throws AuthorizationException 403 for inactive accounts (`active` middleware)
     */
    public function index(ListMyReportsRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $reports = Report::query()
            ->where('author_id', $user->id)
            ->with('category')
            ->withCount('upvoters as upvotes_count')
            ->latest()
            ->orderByDesc('id')
            ->paginate((int) config('menel.my_reports_per_page'))
            ->withQueryString();

        return MyReportResource::collection($reports);
    }
}
