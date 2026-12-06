<?php

namespace App\Actions;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\ValueObjects\Point;
use Illuminate\Support\Facades\DB;

/**
 * Creates a report in `submitted` together with the first history row (old_status = null).
 * Creation is not a status transition, so it does not go through ChangeReportStatus (B027).
 */
class SubmitReport
{
    public function handle(User $author, int $categoryId, Point $location, string $description): Report
    {
        return DB::transaction(function () use ($author, $categoryId, $location, $description): Report {
            $report = new Report([
                'category_id' => $categoryId,
                'location' => $location,
                'description' => $description,
            ]);
            $report->author()->associate($author);
            $report->status = ReportStatus::Submitted;
            $report->save();

            $report->statusChanges()->create([
                'old_status' => null,
                'new_status' => ReportStatus::Submitted,
                'actor_id' => $author->id,
            ]);

            return $report;
        });
    }
}
