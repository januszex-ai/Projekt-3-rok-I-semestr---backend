<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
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
        return [
            'role' => ['required_without:is_active', 'string', Rule::enum(UserRole::class)],
            'is_active' => ['required_without:role', 'boolean'],
        ];
    }

    public function role(): ?UserRole
    {
        $role = $this->validated('role');

        return $role === null ? null : UserRole::from($role);
    }

    public function isActive(): ?bool
    {
        return $this->has('is_active') ? $this->boolean('is_active') : null;
    }
}
