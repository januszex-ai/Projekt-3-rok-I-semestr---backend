<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListNotificationsRequest;
use App\Http\Requests\MarkNotificationsAsReadRequest;
use App\Http\Resources\NotificationResource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    /**
     * List my notifications.
     *
     * The signed-in user's notifications, newest first, 15 per page. `meta.unread_count` is the number of
     * all unread notifications (not only on this page), e.g. for the bell badge.
     *
     * @throws AuthorizationException 403 for inactive accounts (`active` middleware)
     */
    public function index(ListNotificationsRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $notifications = $user->notifications()
            ->paginate((int) config('menel.notifications_per_page'))
            ->withQueryString();

        return NotificationResource::collection($notifications)->additional([
            'meta' => [
                /** Number of all unread notifications of the user. */
                'unread_count' => $user->unreadNotifications()->count(),
            ],
        ]);
    }

    /**
     * Mark my notifications as read.
     *
     * Marks the given `ids` (the user's own notifications) as read, or every unread notification when `ids`
     * is omitted. Already read notifications keep their original `read_at`. Responds 204.
     *
     * @throws AuthorizationException 403 for inactive accounts (`active` middleware)
     */
    public function markAsRead(MarkNotificationsAsReadRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $ids = $request->ids();

        $user->unreadNotifications()
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->update(['read_at' => now()]);

        return response()->noContent();
    }
}
