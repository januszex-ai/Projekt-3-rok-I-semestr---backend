<?php

namespace App\Http\Resources;

use App\Models\ReportStatusChange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReportStatusChange
 */
class ReportStatusHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->new_status,
            'changed_at' => $this->created_at->toIso8601String(),
        ];
    }
}
