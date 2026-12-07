<?php

namespace App\Actions;

use App\Models\Report;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Follows or unfollows a report (status-change notifications). Both operations are idempotent.
 */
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
            // Already following (double click or concurrent request): the primary key keeps one row.
            return false;
        }

        return true;
    }

    public function unfollow(Report $report, User $user): void
    {
        $report->followers()->detach($user->id);
    }
}
