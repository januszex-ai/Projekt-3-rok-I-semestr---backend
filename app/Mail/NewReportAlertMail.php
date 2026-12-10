<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Polish operational alert for the city office mailbox (`MUNICIPAL_ALERT_EMAIL`): a new report was submitted.
 * Queued. Contains no data of the author (the alert mailbox is outside the staff panel's access control).
 */
class NewReportAlertMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly int $reportId,
        public readonly string $categoryName,
        public readonly string $description,
        public readonly float $lat,
        public readonly float $lng,
        public readonly int $photosCount,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Nowe zgłoszenie #{$this->reportId}: {$this->categoryName}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.new-report-alert');
    }
}
