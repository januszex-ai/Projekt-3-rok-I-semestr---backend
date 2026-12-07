<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public report details: everything a guest may see. Never exposes the author.
 *
 * @mixin Report
 */
class ReportResource extends JsonResource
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
            /** Photos in upload order. */
            'photos' => ReportPhotoResource::collection($this->photos),
            /** ISO 8601, UTC. */
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
