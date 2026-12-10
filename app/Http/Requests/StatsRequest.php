<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/**
 * Query parameters of the public statistics (GET /api/v1/stats). Both days are optional;
 * without them the statistics cover all reports.
 */
class StatsRequest extends FormRequest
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
            /** Reports created on or after this day (`Y-m-d`, UTC). */
            'from' => ['sometimes', 'date_format:Y-m-d'],
            /** Reports created on or before this day (`Y-m-d`, UTC, inclusive). */
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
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
