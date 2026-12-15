<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'ids' => ['sometimes', 'array', 'min:1', 'max:100'],
            'ids.*' => [
                'required',
                'uuid',
                'distinct',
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
