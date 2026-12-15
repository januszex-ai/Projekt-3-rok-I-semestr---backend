<?php

namespace App\Http\Resources;

use App\Enums\PhotoType;
use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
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
            'upvotes_count' => (int) $this->upvotes_count,
            'has_upvoted' => (bool) $this->has_upvoted,
            'is_following' => (bool) $this->is_following,
            'photos' => ReportPhotoResource::collection($this->photos->where('type', PhotoType::Report)->values()),
            'after_fix_photos' => ReportPhotoResource::collection($this->photos->where('type', PhotoType::AfterFix)->values()),
            'history' => ReportStatusHistoryResource::collection($this->statusChanges),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
