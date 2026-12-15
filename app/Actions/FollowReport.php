<?php

namespace App\Actions;

use App\Models\Report;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class FollowReport
{
    /**
     * @return bool true when the user started following now, false when they already followed
     */
    public function follow(Report $report, User $user): bool
    {
        try {
            $report->followers()->attach($user->id);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function unfollow(Report $report, User $user): void
    {
        $report->followers()->detach($user->id);
    }
}
