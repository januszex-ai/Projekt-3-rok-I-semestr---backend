<?php

namespace App\Notifications;

use App\Enums\ReportStatus;
use App\Mail\ReportStatusChangedMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Tells a follower that a report they follow changed status (B050): stored for the in-app list
 * (`database`, read by B052) and sent by e-mail. Holds plain values captured when the status changed,
 * so a queued notification describes that change even if the report changes again before it is sent.
 */
class ReportStatusChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $reportId,
        public readonly string $categoryName,
        public readonly ?ReportStatus $oldStatus,
        public readonly ReportStatus $newStatus,
        public readonly ?string $reason = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): ReportStatusChangedMail
    {
        return (new ReportStatusChangedMail(
            $this->reportId,
            $this->categoryName,
            $this->newStatus->label(),
            $this->reason,
            $this->url(),
        ))->to($notifiable->email, $notifiable->name);
    }

    /**
     * Stored in `notifications.data`.
     *
     * @return array{report_id: int, category: string, old_status: string|null, new_status: string, status_label: string, reason: string|null, url: string}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'report_id' => $this->reportId,
            'category' => $this->categoryName,
            'old_status' => $this->oldStatus?->value,
            'new_status' => $this->newStatus->value,
            'status_label' => $this->newStatus->label(),
            'reason' => $this->reason,
            'url' => $this->url(),
        ];
    }

    private function url(): string
    {
        return config('menel.frontend_url').str_replace('{id}', (string) $this->reportId, (string) config('menel.report_path'));
    }
}
