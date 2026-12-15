<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\FollowReport;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReportFollowResource;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReportFollowController extends Controller
{
    /**
     * Follow a report.
     *
     * The user will be notified about its status changes. Idempotent: 201 when the user starts
     * following, 200 when they already followed. Rejected reports respond 404.
     * Requires an active account (inactive → 403).
     */
    public function store(Request $request, Report $report, FollowReport $follows): JsonResponse
    {
        Gate::authorize('follow', $report);

        /** @var User $user */
        $user = $request->user();
        $started = $follows->follow($report, $user);
        $resource = new ReportFollowResource($report->loadFollowState($user));

        if (! $started) {
            /**
             * The user already followed the report; nothing changed.
             *
             * @status 200
             */
            return $resource->response();
        }

        /**
         * The user now follows the report.
         *
         * @status 201
         */
        return $resource->response()->setStatusCode(201);
    }

    /**
     * Unfollow a report.
     *
     * Idempotent: 204 also when the user did not follow it. Rejected reports respond 404.
     * Requires an active account (inactive → 403).
     */
    public function destroy(Request $request, Report $report, FollowReport $follows): Response
    {
        Gate::authorize('follow', $report);

        /** @var User $user */
        $user = $request->user();
        $follows->unfollow($report, $user);

        return response()->noContent();
    }
}
