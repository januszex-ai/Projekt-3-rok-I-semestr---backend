<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReportCommentRequest;
use App\Http\Resources\ReportCommentResource;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ReportCommentController extends Controller
{
    /**
     * List official comments.
     *
     * Comments written by city staff, oldest first, 15 per page. The author is always shown as
     * "Urząd". Rejected reports respond 404 (except for staff).
     *
     * @unauthenticated
     */
    public function index(Request $request, Report $report): AnonymousResourceCollection
    {
        // Public route: statefulApi() starts the SPA session, so staff are recognised here too.
        /** @var User|null $viewer */
        $viewer = $request->user();
        Gate::forUser($viewer)->authorize('viewAny', [ReportComment::class, $report]);

        $comments = $report->comments()->paginate((int) config('menel.comments_per_page'));

        return ReportCommentResource::collection($comments);
    }

    /**
     * Post an official comment.
     *
     * Officers and admins only (residents → 403, inactive accounts → 403). The comment is public
     * and signed as "Urząd"; `body` is stored as plain text.
     */
    public function store(StoreReportCommentRequest $request, Report $report): JsonResponse
    {
        $comment = new ReportComment(['body' => $request->string('body')->toString()]);
        $comment->report()->associate($report);
        $comment->author()->associate($request->user());
        $comment->save();

        return (new ReportCommentResource($comment))->response()->setStatusCode(201);
    }
}
