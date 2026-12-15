<?php

namespace App\Listeners;

use App\Events\ReportStatusChanged;
use App\Notifications\ReportStatusChangedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

class SendReportStatusChangedNotifications implements ShouldQueue
{
    public function handle(ReportStatusChanged $event): void
    {
        $report = $event->report->loadMissing('category');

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
