<?php

namespace App\Http\Resources;

use App\Models\ReportComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public official comment. The staff member who wrote it is never exposed.
 *
 * @mixin ReportComment
 */
class ReportCommentResource extends JsonResource
{
    /** Public author label of every official comment. */
    public const AUTHOR = 'Urząd';

    /**
     * @return array{id: int, body: string, author: string, created_at: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            /** Plain text exactly as written (not HTML): render it as text, never as markup. */
            'body' => $this->body,
            /** Always "Urząd" (city office). */
            'author' => self::AUTHOR,
            /** ISO 8601, UTC. */
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
