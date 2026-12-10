<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Category in the admin panel (GET|POST|PATCH /api/v1/admin/categories), including inactive ones.
 * Expects `reports_count` to be loaded (`withCount('reports')` / `loadCount('reports')`).
 *
 * @mixin Category
 */
class AdminCategoryResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, slug: string, icon: string|null, is_active: bool, reports_count: int, created_at: string|null, updated_at: string|null}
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
            /** `false` = retired: hidden from residents, existing reports keep it. */
            'is_active' => $this->is_active,
            /** Number of reports in this category (any status). */
            'reports_count' => (int) $this->reports_count,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
