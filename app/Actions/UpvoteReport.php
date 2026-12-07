<?php

namespace App\Actions;

use App\Models\Report;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Adds or removes a user's upvote. Both operations are idempotent; reports in a final
 * status (resolved, rejected) no longer accept changes, so their count stays frozen.
 */
class UpvoteReport
{
    /**
     * @return bool true when the upvote was added now, false when it already existed
     *
     * @throws ValidationException when the report is resolved or rejected
     */
    public function add(Report $report, User $user): bool
    {
        $this->ensureOpen($report);

        try {
            $report->upvoters()->attach($user->id);
        } catch (UniqueConstraintViolationException) {
            // Already upvoted (double click or concurrent request): the primary key keeps one row.
            return false;
        }

        return true;
    }

    /**
     * @throws ValidationException when the report is resolved or rejected
     */
    public function remove(Report $report, User $user): void
    {
        $this->ensureOpen($report);

        $report->upvoters()->detach($user->id);
    }

    private function ensureOpen(Report $report): void
    {
        if ($report->status->isFinal()) {
            throw ValidationException::withMessages([
                'status' => 'Upvotes cannot be changed on a resolved or rejected report.',
            ]);
        }
    }
}
