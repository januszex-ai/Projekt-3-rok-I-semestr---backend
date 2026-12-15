<?php

namespace App\Http\Resources;

use App\Models\ReportComment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReportComment
 */
class ReportCommentResource extends JsonResource
{
    public const AUTHOR = 'Urząd';

    /**
     * @return array{id: int, body: string, author: string, created_at: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => self::AUTHOR,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
