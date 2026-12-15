<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReportAssignedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly int $reportId,
        public readonly string $categoryName,
        public readonly string $statusLabel,
        public readonly string $description,
        public readonly ?string $assignedBy,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Przypisano Ci zgłoszenie #{$this->reportId}: {$this->categoryName}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.report-assigned');
    }
}
