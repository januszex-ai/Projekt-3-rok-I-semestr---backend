<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\UpvoteReport;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReportUpvoteResource;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReportUpvoteController extends Controller
{
    /**
     * Upvote a report.
     *
     * "This affects me too". Idempotent: 201 when the upvote is added, 200 when the user had already
     * upvoted (nothing changes). Rejected reports respond 404; resolved reports respond 422.
     * Requires an active account (inactive → 403).
     */
    public function store(Request $request, Report $report, UpvoteReport $upvotes): JsonResponse
    {
        Gate::authorize('upvote', $report);

        /** @var User $user */
        $user = $request->user();
        $added = $upvotes->add($report, $user);
        $resource = new ReportUpvoteResource($report->loadUpvoteState($user));

        if (! $added) {
            /**
             * The user had already upvoted the report; nothing changed.
             *
             * @status 200
             */
            return $resource->response();
        }

        /**
         * The upvote was added.
         *
         * @status 201
         */
        return $resource->response()->setStatusCode(201);
    }

    /**
     * Remove an upvote.
     *
     * Idempotent: 204 also when the user had not upvoted. Rejected reports respond 404;
     * resolved reports respond 422. Requires an active account (inactive → 403).
     */
    public function destroy(Request $request, Report $report, UpvoteReport $upvotes): Response
    {
        Gate::authorize('upvote', $report);

        /** @var User $user */
        $user = $request->user();
        $upvotes->remove($report, $user);

        return response()->noContent();
    }
}
