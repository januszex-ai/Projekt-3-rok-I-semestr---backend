<?php

namespace App\Listeners;

use App\Events\ReportStatusChanged;
use App\Notifications\ReportStatusChangedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * Notifies the followers of a report about its new status (B050). Queued, so changing a status does not wait
 * for the recipients to be loaded; the event itself is dispatched only after the change was committed.
 * Registered by Laravel's listener discovery (type-hinted event in handle()).
 */
class SendReportStatusChangedNotifications implements ShouldQueue
{
    public function handle(ReportStatusChanged $event): void
    {
        $report = $event->report->loadMissing('category');

        // Active followers only (inactive accounts cannot sign in); never the person who made the change.
        $recipients = $report->followers()
            ->where('users.is_active', true)
            ->when($event->actor !== null, fn ($query) => $query->whereKeyNot($event->actor?->getKey()))
            ->get();

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send($recipients, new ReportStatusChangedNotification(
            $report->id,
            $report->category->name,
            $event->oldStatus,
            $event->newStatus,
            $event->reason,
        ));
    }
}
