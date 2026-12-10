<?php

namespace App\Actions;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes a user's role and/or active flag on behalf of an admin (B058).
 *
 * - An admin cannot remove their own admin role or deactivate their own account (422), so the
 *   panel can never lock out the admin who is using it.
 * - Every actual change writes an audit entry (`user.role_changed`, `user.activation_changed`);
 *   values that do not change are ignored.
 * - Deactivation ends the user's sessions (database session rows, "remember me" token) and clears
 *   the assignee of their open reports: the status stays, `assigned_to_id` becomes null and each
 *   report gets a `report.unassigned` audit entry, so the reports return to the staff pool.
 *
 * Everything runs in one transaction.
 */
class UpdateUserAccess
{
    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  UserRole|null  $role  new role, null = unchanged
     * @param  bool|null  $isActive  new active flag, null = unchanged
     *
     * @throws ValidationException 422 on `role` / `is_active` when the admin demotes or deactivates themselves
     */
    public function handle(User $user, ?UserRole $role, ?bool $isActive, User $actor): User
    {
        if ($user->is($actor)) {
            if ($role !== null && $role !== UserRole::Admin) {
                throw ValidationException::withMessages(['role' => 'You cannot remove your own admin role.']);
            }

            if ($isActive === false) {
                throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
            }
        }

        return DB::transaction(function () use ($user, $role, $isActive, $actor): User {
            // Re-read under a row lock: concurrent admin changes of the same account are applied one after another.
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($role !== null && $role !== $locked->role) {
                $this->audit->log(
                    AuditAction::UserRoleChanged,
                    $locked,
                    ['role' => $locked->role->value],
                    ['role' => $role->value],
                    $actor,
                );
                $locked->role = $role;
            }

            if ($isActive !== null && $isActive !== $locked->is_active) {
                $this->audit->log(
                    AuditAction::UserActivationChanged,
                    $locked,
                    ['is_active' => $locked->is_active],
                    ['is_active' => $isActive],
                    $actor,
                );
                $locked->is_active = $isActive;

                if (! $isActive) {
                    $this->endSessions($locked);
                    $this->clearOpenAssignments($locked, $actor);
                }
            }

            $locked->save();

            return $locked;
        });
    }

    /**
     * Signs the user out everywhere: deletes their database sessions and rotates the remember token,
     * which invalidates "remember me" cookies. (Requests from a kept session would get 403 anyway,
     * because the `active` / `role` middleware rejects inactive accounts.)
     */
    private function endSessions(User $user): void
    {
        $user->setRememberToken(Str::random(60));

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->delete();
        }
    }

    /**
     * Removes the user as the assignee of every report that is still open. Resolved and rejected
     * reports keep their assignee as history.
     */
    private function clearOpenAssignments(User $user, User $actor): void
    {
        $reports = Report::query()
            ->where('assigned_to_id', $user->getKey())
            ->whereIn('status', ReportStatus::open())
            ->lockForUpdate()
            ->get(['id', 'assigned_to_id']);

        foreach ($reports as $report) {
            $report->assignee()->dissociate();
            $report->save();

            $this->audit->log(
                AuditAction::ReportUnassigned,
                $report,
                ['assigned_to_id' => $user->getKey()],
                ['assigned_to_id' => null],
                $actor,
            );
        }
    }
}
