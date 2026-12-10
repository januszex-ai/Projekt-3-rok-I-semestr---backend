<?php

namespace App\Http\Resources;

use App\Enums\PhotoType;
use App\Models\ReportPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public report photo. Never exposes who uploaded it.
 *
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
            /** `report` (attached by the author) or `after_fix` (attached by staff when resolving). */
            'type' => $this->type,
            /** Absolute URL of the JPEG (EXIF/GPS metadata removed). */
            'url' => $this->url,
        ];
    }
}
