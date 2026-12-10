<?php

namespace App\Http\Requests\Admin;

use App\Enums\AuditAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Query parameters of the audit log (GET /api/v1/admin/audit-logs).
 * Access (admin) is checked by the `role` middleware on the route group.
 */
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
            /** Only these actions, e.g. `report.status_changed`, `user.role_changed`. Default: all actions. */
            'action' => ['sometimes', 'array'],
            'action.*' => ['string', 'distinct', Rule::enum(AuditAction::class)],
            /** Only entries made by this user (user ID). */
            'actor_id' => ['sometimes', 'integer', Rule::exists('users', 'id')],
            /** Entries created on or after this day (`Y-m-d`, UTC). */
            'from' => ['sometimes', 'date_format:Y-m-d'],
            /** Entries created on or before this day (`Y-m-d`, UTC, inclusive). */
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            /** Page number (15 entries per page). */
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
