<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A possible duplicate shown in the report wizard. Never exposes the author.
 *
 * @mixin Report
 */
class NearbyReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => new CategoryResource($this->category),
            'status' => $this->status,
            'description' => $this->description,
            'lat' => round($this->lat, 7),
            'lng' => round($this->lng, 7),
            /** Great-circle distance from the requested point, in whole metres. */
            'distance_m' => (int) round((float) $this->distance_m),
            /** ISO 8601, UTC. */
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
