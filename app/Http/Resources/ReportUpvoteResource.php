<?php

namespace App\Http\Resources;

use App\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Upvote state of a report after POST /reports/{report}/upvote.
 *
 * @mixin Report
 */
class ReportUpvoteResource extends JsonResource
{
    /**
     * @return array{report_id: int, upvotes_count: int, has_upvoted: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'report_id' => $this->id,
            /** Number of users who upvoted the report. */
            'upvotes_count' => (int) $this->upvotes_count,
            /** Whether the signed-in user has upvoted the report. */
            'has_upvoted' => (bool) $this->has_upvoted,
        ];
    }
}
