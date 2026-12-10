<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAuditLogsRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    /**
     * List audit log entries.
     *
     * Read-only, newest first, 15 per page. Filters combine with AND: `action[]` (one or more actions),
     * `actor_id` (who made the change) and `from` / `to` (days, UTC, inclusive).
     *
     * @throws AuthorizationException 403 for officers, residents and inactive accounts (`role:admin` middleware)
     */
    public function index(ListAuditLogsRequest $request): AnonymousResourceCollection
    {
        $actions = $request->actions();
        $actorId = $request->actorId();
        $from = $request->fromDate();
        $to = $request->toDate();

        $entries = AuditLog::query()
            ->when($actions !== [], fn ($query) => $query->whereIn('action', $actions))
            ->when($actorId !== null, fn ($query) => $query->where('actor_id', $actorId))
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to))
            ->with('actor:id,name,email')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) config('menel.audit_logs_per_page'))
            ->withQueryString();

        return AuditLogResource::collection($entries);
    }
}
