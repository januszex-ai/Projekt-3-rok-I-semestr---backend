<?php

namespace App\Http\Resources;

use App\Models\ReportStatusChange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public status history entry. Deliberately exposes only the new status and when it was set:
 * no actor (staff member), no previous status and no internal reason.
 *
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
            /** Status the report moved into. */
            'status' => $this->new_status,
            /** ISO 8601, UTC. */
            'changed_at' => $this->created_at->toIso8601String(),
        ];
    }
}
