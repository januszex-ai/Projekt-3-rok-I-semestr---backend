<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * One in-app notification of the signed-in user (`notifications` table).
 *
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** UUID. */
            'id' => $this->id,
            /**
             * Kind of notification, e.g. `report_status_changed`; tells the frontend how to read `data`.
             *
             * @example report_status_changed
             */
            'type' => Str::snake(Str::beforeLast(class_basename($this->type), 'Notification')),
            /**
             * Payload stored when the notification was sent. For `report_status_changed`: `report_id`, `category`,
             * `old_status`, `new_status`, `status_label` (Polish), `reason` (rejections only) and `url` (SPA link).
             *
             * @var array<string, mixed>
             */
            'data' => $this->data,
            /** ISO 8601, UTC; null while unread. */
            'read_at' => $this->read_at?->toIso8601String(),
            /** ISO 8601, UTC. */
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
