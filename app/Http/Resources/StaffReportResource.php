<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Report as seen by city staff. Unlike the public resources it includes the author's
 * name and e-mail (to contact the resident) and the assignee.
 *
 * @mixin Report
 */
class StaffReportResource extends JsonResource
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
            'author' => [
                'id' => $this->author->id,
                'name' => $this->author->name,
                'email' => $this->author->email,
            ],
            /** Officer handling the report; null until it is assigned. */
            'assignee' => $this->assignee === null ? null : [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ],
            /** Number of users who upvoted the report. */
            'upvotes_count' => (int) $this->upvotes_count,
            /** Set only for `rejected` reports. */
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
