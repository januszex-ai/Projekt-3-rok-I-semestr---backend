<?php

namespace App\Http\Requests\Admin;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category)],
            'slug' => ['sometimes', 'required', 'string', 'max:100', 'regex:'.StoreCategoryRequest::KEBAB_CASE, Rule::unique('categories', 'slug')->ignore($category)],
            'icon' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:'.StoreCategoryRequest::KEBAB_CASE],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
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
