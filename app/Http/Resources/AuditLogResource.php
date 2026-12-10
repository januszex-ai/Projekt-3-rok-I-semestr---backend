<?php

namespace App\Http\Resources;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Audit log entry for admins (GET /api/v1/admin/audit-logs). Expects `actor` to be eager loaded.
 *
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array{id: int, action: string, actor: array{id: int, name: string, email: string}|null, subject_type: string, subject_id: int, old_values: array<string, mixed>|null, new_values: array<string, mixed>|null, ip: string|null, created_at: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            /** What happened, e.g. `report.status_changed`, `report.assigned`, `user.role_changed`, `category.updated`. */
            'action' => $this->action->value,
            /** Who did it; null for console/queue actions or when the account no longer exists. */
            'actor' => $this->actor === null ? null : [
                'id' => $this->actor->id,
                'name' => $this->actor->name,
                'email' => $this->actor->email,
            ],
            /** Kind of the changed record: `report`, `user` or `category`. */
            'subject_type' => $this->subject_type,
            /** ID of the changed record. */
            'subject_id' => $this->subject_id,
            /** Changed attributes before the action (null when the record was created). */
            'old_values' => $this->old_values,
            /** Changed attributes after the action. */
            'new_values' => $this->new_values,
            /** IP address of the request. */
            'ip' => $this->ip,
            /** ISO 8601, UTC. */
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
