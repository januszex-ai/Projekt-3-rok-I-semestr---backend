<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Body of POST /api/v1/me/notifications/read. Without `ids` every unread notification is marked as read.
 * Authentication and the active-account check are done by route middleware.
 */
class MarkNotificationsAsReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            /** IDs of the signed-in user's notifications to mark as read. Omit to mark all of them. */
            'ids' => ['sometimes', 'array', 'min:1', 'max:100'],
            /** Notification ID (UUID) belonging to the signed-in user. */
            'ids.*' => [
                'required',
                'uuid',
                'distinct',
                // Another user's notification fails exactly like an unknown ID (nothing is revealed).
                Rule::exists('notifications', 'id')->where(fn (Builder $query) => $query
                    ->where('notifiable_type', $user->getMorphClass())
                    ->where('notifiable_id', $user->getKey())),
            ],
        ];
    }

    /**
     * @return list<string>|null null = all unread notifications
     */
    public function ids(): ?array
    {
        /** @var list<string>|null $ids */
        $ids = $this->validated('ids');

        return $ids;
    }
}
