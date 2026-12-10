<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Light map marker. Never exposes the author or the description.
 *
 * @mixin Report
 */
class ReportMarkerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lat' => round($this->lat, 7),
            'lng' => round($this->lng, 7),
            'category' => [
                'id' => $this->category->id,
                'slug' => $this->category->slug,
                'icon' => $this->category->icon,
            ],
            'status' => $this->status,
            /** Number of users who upvoted the report. */
            'upvotes_count' => (int) $this->upvotes_count,
        ];
    }
}
