<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The single entry point for writing the audit log (CLAUDE.md section 8): every status change,
 * assignment, role/activation change and category change calls log(). Call it inside the same
 * DB transaction as the change, so the entry exists only if the change was committed.
 */
class AuditLogger
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Request $request,
    ) {}

    /**
     * @param  array<string, mixed>|null  $old  changed attributes before the action (null when created)
     * @param  array<string, mixed>|null  $new  changed attributes after the action
     * @param  User|null  $actor  defaults to the signed-in user; null for console/queue actions
     */
    public function log(AuditAction $action, Model $subject, ?array $old = null, ?array $new = null, ?User $actor = null): AuditLog
    {
        if ($actor === null) {
            $user = $this->auth->guard()->user();
            $actor = $user instanceof User ? $user : null;
        }

        return AuditLog::query()->create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip' => $this->request->ip(),
        ]);
    }
}
