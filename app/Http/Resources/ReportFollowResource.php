<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Follow state of a report after POST /reports/{report}/follow.
 *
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
            /** Whether the signed-in user follows the report. */
            'is_following' => (bool) $this->is_following,
        ];
    }
}
