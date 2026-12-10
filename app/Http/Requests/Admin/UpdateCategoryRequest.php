<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Body of PATCH /api/v1/admin/categories/{category}: only the sent fields change.
 * Access (admin) is checked by the `role` middleware.
 */
class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Category $category */
        $category = $this->route('category');

        return [
            /** Polish display name, unique (case-insensitive). */
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category)],
            /** Unique kebab-case identifier. Not changed when only `name` changes. */
            'slug' => ['sometimes', 'required', 'string', 'max:100', 'regex:'.StoreCategoryRequest::KEBAB_CASE, Rule::unique('categories', 'slug')->ignore($category)],
            /** Lucide icon name in kebab-case; `null` removes the icon. */
            'icon' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:'.StoreCategoryRequest::KEBAB_CASE],
            /** `false` deactivates the category (hidden from residents, existing reports keep it); `true` restores it. */
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Only the fields present in the request.
     *
     * @return array{name?: string, slug?: string, icon?: string|null, is_active?: bool}
     */
    public function categoryData(): array
    {
        $data = $this->safe()->only(['name', 'slug', 'icon']);

        if ($this->has('is_active')) {
            $data['is_active'] = $this->boolean('is_active');
        }

        return $data;
    }
}
