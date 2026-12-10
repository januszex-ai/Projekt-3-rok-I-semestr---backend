<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Query parameters of the heatmap (GET /api/v1/admin/stats/heatmap).
 * Access (admin) is checked by the `role` middleware on the route group.
 */
class HeatmapRequest extends FormRequest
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
            /** Only reports in this category (category ID, active or not). */
            'category_id' => ['sometimes', 'integer', Rule::exists('categories', 'id')],
            /** Reports created on or after this day (`Y-m-d`, UTC). */
            'from' => ['sometimes', 'date_format:Y-m-d'],
            /** Reports created on or before this day (`Y-m-d`, UTC, inclusive). */
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function categoryId(): ?int
    {
        $categoryId = $this->validated('category_id');

        return $categoryId === null ? null : (int) $categoryId;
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
