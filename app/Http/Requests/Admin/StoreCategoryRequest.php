<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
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
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
            'slug' => ['required', 'string', 'max:100', 'regex:'.self::KEBAB_CASE, Rule::unique('categories', 'slug')],
            'icon' => ['nullable', 'string', 'max:50', 'regex:'.self::KEBAB_CASE],
            /**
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
