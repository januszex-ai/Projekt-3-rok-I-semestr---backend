<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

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
