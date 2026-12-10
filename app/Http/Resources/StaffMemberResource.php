<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Staff member as an option in the assignee select (GET /api/v1/staff/users).
 *
 * @mixin User
 */
class StaffMemberResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, role: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            /** `officer` or `admin`. */
            'role' => $this->role->value,
        ];
    }
}
