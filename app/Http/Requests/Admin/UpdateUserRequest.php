<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Body of PATCH /api/v1/admin/users/{user}: at least one of `role`, `is_active`.
 * Access (admin) is checked by the `role` middleware; the self-demotion rule by UpdateUserAccess.
 */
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
            /** New role. Required when `is_active` is missing. */
            'role' => ['required_without:is_active', 'string', Rule::enum(UserRole::class)],
            /** `false` deactivates the account (ends its sessions, clears its open report assignments). Required when `role` is missing. */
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
