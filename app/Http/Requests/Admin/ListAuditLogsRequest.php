<?php

namespace App\Http\Requests\Admin;

use App\Enums\AuditAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ListAuditLogsRequest extends FormRequest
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
        return [
            'action' => ['sometimes', 'array'],
            'action.*' => ['string', 'distinct', Rule::enum(AuditAction::class)],
            'actor_id' => ['sometimes', 'integer', Rule::exists('users', 'id')],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<AuditAction>
     */
    public function actions(): array
    {
        return array_map(fn (string $value): AuditAction => AuditAction::from($value), $this->validated('action', []));
    }

    public function actorId(): ?int
    {
        $actorId = $this->validated('actor_id');

        return $actorId === null ? null : (int) $actorId;
    }

    public function fromDate(): ?Carbon
    {
        $from = $this->validated('from');

        return $from === null ? null : Carbon::createFromFormat('Y-m-d', $from, 'UTC')->startOfDay();
    }

    public function toDate(): ?Carbon
    {
        $to = $this->validated('to');

        return $to === null ? null : Carbon::createFromFormat('Y-m-d', $to, 'UTC')->endOfDay();
    }
}
