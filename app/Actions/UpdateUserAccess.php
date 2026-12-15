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
