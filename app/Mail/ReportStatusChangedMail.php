<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Polish e-mail to a follower: the report's category, its new status and a link to the report in the SPA.
 * Built by ReportStatusChangedNotification::toMail(), which already runs on the queue.
 */
class ReportStatusChangedMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly int $reportId,
        public readonly string $categoryName,
        public readonly string $statusLabel,
        public readonly ?string $reason,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Zgłoszenie #{$this->reportId}: {$this->statusLabel}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.report-status-changed');
    }
}
