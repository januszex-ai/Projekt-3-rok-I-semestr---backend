<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public report statistics for a period (GET /api/v1/stats). Wraps the array built by ReportStatistics.
 *
 * @property-read array{from: string|null, to: string|null, total: int, resolved: int, average_resolution_days: float|null, categories: list<array{id: int, name: string, slug: string, icon: string|null, count: int}>} $resource
 */
class StatsResource extends JsonResource
{
    /**
     * @return array{period: array{from: string|null, to: string|null}, total: int, resolved: int, average_resolution_days: float|null, categories: list<array{id: int, name: string, slug: string, icon: string|null, count: int}>}
     */
    public function toArray(Request $request): array
    {
        return [
            /** Requested days (`Y-m-d`, UTC, inclusive); null = no limit. */
            'period' => [
                'from' => $this->resource['from'],
                'to' => $this->resource['to'],
            ],
            /** Reports created in the period (rejected reports are never counted). */
            'total' => $this->resource['total'],
            /** Of these, reports in status `resolved`. */
            'resolved' => $this->resource['resolved'],
            /** Average time from submission to resolution in days (one decimal); null when nothing was resolved. */
            'average_resolution_days' => $this->resource['average_resolution_days'],
            /** Reports per category, most reports first; active categories are listed even with 0. */
            'categories' => $this->resource['categories'],
        ];
    }
}
