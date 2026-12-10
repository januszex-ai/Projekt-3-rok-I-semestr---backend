<?php

namespace App\Http\Requests\Staff;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Query parameters of the staff report list (GET /api/v1/staff/reports).
 * Access (officer/admin) is checked by the `role` middleware on the route group.
 */
class ListStaffReportsRequest extends FormRequest
{
    /** Allowed `sort` values; a leading "-" means descending. */
    public const SORTS = ['created_at', '-created_at', 'upvotes_count', '-upvotes_count'];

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
            /** Only these statuses (all statuses, including `rejected`). Default: every status. */
            'status' => ['sometimes', 'array'],
            'status.*' => ['string', 'distinct', Rule::enum(ReportStatus::class)],
            /** Only reports in these categories (category IDs, active or not). */
            'category' => ['sometimes', 'array'],
            'category.*' => ['integer', 'distinct', Rule::exists('categories', 'id')],
            /** Reports created on or after this day (`Y-m-d`, UTC). */
            'from' => ['sometimes', 'date_format:Y-m-d'],
            /** Reports created on or before this day (`Y-m-d`, UTC, inclusive). */
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            /** `me`: only reports assigned to the signed-in officer. */
            'assigned_to' => ['sometimes', 'string', Rule::in(['me'])],
            /**
             * Sort order; a leading `-` means descending. Ties are ordered by newest ID.
             *
             * @default -created_at
             */
            'sort' => ['sometimes', 'string', Rule::in(self::SORTS)],
            /** Page number (25 reports per page). */
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<ReportStatus>
     */
    public function statuses(): array
    {
        return array_map(fn (string $value): ReportStatus => ReportStatus::from($value), $this->validated('status', []));
    }

    /**
     * @return list<int>
     */
    public function categoryIds(): array
    {
        return array_map('intval', $this->validated('category', []));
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

    public function onlyAssignedToMe(): bool
    {
        return $this->validated('assigned_to') === 'me';
    }

    /**
     * @return array{0: string, 1: 'asc'|'desc'} column and direction
     */
    public function sort(): array
    {
        $sort = (string) $this->validated('sort', '-created_at');

        return str_starts_with($sort, '-') ? [substr($sort, 1), 'desc'] : [$sort, 'asc'];
    }
}
