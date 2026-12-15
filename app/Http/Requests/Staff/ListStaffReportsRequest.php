<?php

namespace App\Http\Requests\Staff;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ListStaffReportsRequest extends FormRequest
{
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
            'status' => ['sometimes', 'array'],
            'status.*' => ['string', 'distinct', Rule::enum(ReportStatus::class)],
            'category' => ['sometimes', 'array'],
            'category.*' => ['integer', 'distinct', Rule::exists('categories', 'id')],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'assigned_to' => ['sometimes', 'string', Rule::in(['me'])],
            /**
             * @default -created_at
             */
            'sort' => ['sometimes', 'string', Rule::in(self::SORTS)],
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
