<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Report
 */
class ReportFollowResource extends JsonResource
{
    /**
     * @return array{report_id: int, is_following: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'report_id' => $this->id,
            'is_following' => (bool) $this->is_following,
        ];
    }
}
