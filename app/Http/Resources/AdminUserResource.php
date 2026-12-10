<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * User account in the admin panel (GET|PATCH /api/v1/admin/users). Admin-only, so it includes the e-mail.
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, email: string, role: string, is_active: bool, created_at: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            /** `resident`, `officer` or `admin`. */
            'role' => $this->role->value,
            /** `false` = deactivated: cannot sign in (403). */
            'is_active' => $this->is_active,
            /** Registration time (ISO 8601). */
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
