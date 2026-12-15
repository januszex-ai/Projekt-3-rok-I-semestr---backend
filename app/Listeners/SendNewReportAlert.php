<?php

namespace App\Listeners;

use App\Events\ReportSubmitted;
use App\Mail\NewReportAlertMail;
use Illuminate\Support\Facades\Mail;

class SendNewReportAlert
{
    public function handle(ReportSubmitted $event): void
    {
        $address = config('menel.municipal_alert_email');

        if (! is_string($address) || trim($address) === '') {
            return;
        }

        $report = $event->report->loadMissing('category')->loadCount('photos');

        Mail::to(trim($address))->send(new NewReportAlertMail(
            $report->id,
            $report->category->name,
            $report->description,
            $report->lat,
            $report->lng,
            (int) $report->photos_count,
            config('menel.frontend_url').str_replace('{id}', (string) $report->id, (string) config('menel.report_path')),
        ));
    }
}
