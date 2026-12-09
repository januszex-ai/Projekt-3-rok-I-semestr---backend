<?php

namespace App\Http\Resources;

use App\Enums\PhotoType;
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
            /** Number of users who upvoted the report. */
            'upvotes_count' => (int) $this->upvotes_count,
            /** Whether the signed-in user has upvoted the report (always false for guests). */
            'has_upvoted' => (bool) $this->has_upvoted,
            /** Whether the signed-in user follows the report (always false for guests; true for the author). */
            'is_following' => (bool) $this->is_following,
            /** Photos attached by the author, in upload order. */
            'photos' => ReportPhotoResource::collection($this->photos->where('type', PhotoType::Report)->values()),
            /** Photos of the fixed fault attached by staff when resolving (empty until `resolved`). */
            'after_fix_photos' => ReportPhotoResource::collection($this->photos->where('type', PhotoType::AfterFix)->values()),
            /** Status history, oldest first. Only the status and its date: staff members are never exposed. */
            'history' => ReportStatusHistoryResource::collection($this->statusChanges),
            /** ISO 8601, UTC. */
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
