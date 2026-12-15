<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Report
 */
class HeatmapPointResource extends JsonResource
{
    /**
     * @return array{lat: float, lng: float}
     */
    public function toArray(Request $request): array
    {
        return [
            'lat' => round($this->lat, 7),
            'lng' => round($this->lng, 7),
        ];
    }
}
