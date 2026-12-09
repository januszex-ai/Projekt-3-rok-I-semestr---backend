<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Report as seen by its own author: every status, including the rejection reason.
 * No author block (it is always the signed-in user) and no staff data (assignee).
 *
 * @mixin Report
 */
class MyReportResource extends JsonResource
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
            /** Number of users who upvoted the report. */
            'upvotes_count' => (int) $this->upvotes_count,
            /** Why the office rejected the report; set only for `rejected` reports. */
            'rejection_reason' => $this->rejection_reason,
            /** ISO 8601, UTC; set only for `resolved` reports. */
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            /** ISO 8601, UTC. */
            'created_at' => $this->created_at?->toIso8601String(),
            /** ISO 8601, UTC. */
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
