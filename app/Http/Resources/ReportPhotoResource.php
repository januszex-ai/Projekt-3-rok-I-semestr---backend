<?php

namespace App\Http\Resources;

use App\Enums\PhotoType;
use App\Models\ReportPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReportPhoto
 */
class ReportPhotoResource extends JsonResource
{
    /**
     * @return array{id: int, type: PhotoType, url: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'url' => $this->url,
        ];
    }
}
