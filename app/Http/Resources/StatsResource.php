<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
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
            'period' => [
                'from' => $this->resource['from'],
                'to' => $this->resource['to'],
            ],
            'total' => $this->resource['total'],
            'resolved' => $this->resource['resolved'],
            'average_resolution_days' => $this->resource['average_resolution_days'],
            'categories' => $this->resource['categories'],
        ];
    }
}
