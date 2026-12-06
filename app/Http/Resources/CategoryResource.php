<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public category (used for map filters and the report wizard).
 *
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, slug: string, icon: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            /** Polish display name, e.g. "Oświetlenie uliczne". */
            'name' => $this->name,
            'slug' => $this->slug,
            /** Lucide icon name, e.g. "lightbulb". */
            'icon' => $this->icon,
        ];
    }
}
