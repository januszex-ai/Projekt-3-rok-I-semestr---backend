<?php

namespace App\Listeners;

use App\Events\ReportAssigned;
use App\Mail\ReportAssignedMail;
use Illuminate\Support\Facades\Mail;

/**
 * E-mails the staff member a report was assigned (or re-assigned) to (B053). Nobody is e-mailed about
 * their own action, so self-assignment sends nothing. The mail itself is queued (ReportAssignedMail
 * implements ShouldQueue). Registered by Laravel's listener discovery (type-hinted event in handle()).
 */
class SendReportAssignedMail
{
    public function handle(ReportAssigned $event): void
    {
        $assignee = $event->assignee;

        if ($event->actor !== null && $event->actor->is($assignee)) {
            return;
        }

        $report = $event->report->loadMissing('category');

        Mail::to($assignee)->send(new ReportAssignedMail(
            $report->id,
            $report->category->name,
            $report->status->label(),
            $report->description,
            $event->actor?->name,
            config('menel.frontend_url').str_replace('{id}', (string) $report->id, (string) config('menel.report_path')),
        ));
    }
}
