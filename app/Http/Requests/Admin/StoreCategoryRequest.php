<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Body of POST /api/v1/admin/categories. Access (admin) is checked by the `role` middleware.
 * Without `slug`, it is generated from `name` ("Oświetlenie uliczne" → "oswietlenie-uliczne").
 */
class StoreCategoryRequest extends FormRequest
{
    /** Lowercase ASCII words joined by single hyphens; used for `slug` and `icon`. */
    public const KEBAB_CASE = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (blank($this->input('slug')) && is_string($name)) {
            $this->merge(['slug' => Str::slug($name)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Polish display name, unique (case-insensitive), e.g. "Oświetlenie uliczne". */
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
            /** Unique kebab-case identifier. Default: generated from `name`. */
            'slug' => ['required', 'string', 'max:100', 'regex:'.self::KEBAB_CASE, Rule::unique('categories', 'slug')],
            /** Lucide icon name in kebab-case, e.g. "lightbulb". */
            'icon' => ['nullable', 'string', 'max:50', 'regex:'.self::KEBAB_CASE],
            /**
             * `false` hides the category from residents (public list, new reports).
             *
             * @default true
             */
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{name: string, slug: string, icon: string|null, is_active: bool}
     */
    public function categoryData(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'slug' => $this->string('slug')->toString(),
            'icon' => $this->validated('icon'),
            'is_active' => $this->boolean('is_active', true),
        ];
    }
}
