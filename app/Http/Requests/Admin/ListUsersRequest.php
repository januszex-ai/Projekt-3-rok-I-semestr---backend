<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query parameters of the admin user list (GET /api/v1/admin/users).
 * Access (admin) is checked by the `role` middleware on the route group.
 */
class ListUsersRequest extends FormRequest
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
            /** Case-insensitive fragment of the name or e-mail. */
            'search' => ['sometimes', 'string', 'max:255'],
            /** Only users with this role. */
            'role' => ['sometimes', 'string', Rule::enum(UserRole::class)],
            /** Page number (15 users per page). */
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function search(): ?string
    {
        $search = trim((string) $this->validated('search', ''));

        return $search === '' ? null : $search;
    }

    public function role(): ?UserRole
    {
        $role = $this->validated('role');

        return $role === null ? null : UserRole::from($role);
    }
}
