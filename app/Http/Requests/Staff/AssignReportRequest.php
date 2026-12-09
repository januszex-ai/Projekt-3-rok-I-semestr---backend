<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Body of POST /api/v1/staff/reports/{report}/assign.
 * Access (officer/admin) is checked by the `role` middleware on the route group.
 */
class AssignReportRequest extends FormRequest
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
            /** ID of an active officer or admin (see GET /api/v1/staff/users). */
            'assigned_to_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn (Builder $query) => $query
                    ->where('is_active', true)
                    ->whereIn('role', [UserRole::Officer->value, UserRole::Admin->value])),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assigned_to_id.exists' => 'The selected user must be an active officer or admin.',
        ];
    }

    public function assignee(): User
    {
        return User::query()->findOrFail($this->integer('assigned_to_id'));
    }
}
