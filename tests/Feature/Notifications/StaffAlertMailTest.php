<?php

namespace Tests\Feature\Notifications;

use App\Enums\ReportStatus;
use App\Events\ReportAssigned;
use App\Events\ReportSubmitted;
use App\Listeners\SendNewReportAlert;
use App\Listeners\SendReportAssignedMail;
use App\Mail\NewReportAlertMail;
use App\Mail\ReportAssignedMail;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StaffAlertMailTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private User $resident;

    private User $officer;

    private User $assignee;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('public');
        config([
            'menel.frontend_url' => 'http://spa.menel.test',
            'menel.municipal_alert_email' => 'urzad@example.com',
        ]);
        $this->category = Category::factory()->create(['name' => 'Oświetlenie uliczne']);
        $this->resident = User::factory()->create(['email' => 'mieszkaniec@example.com']);
        $this->officer = User::factory()->officer()->create(['name' => 'Anna Urzędniczka']);
        $this->assignee = User::factory()->officer()->create(['name' => 'Bartosz Brygadzista', 'email' => 'brygadzista@example.com']);
    }

    private function submit(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->resident)->post('/api/v1/reports', array_merge([
            'category_id' => $this->category->id,
            'lat' => 51.2070123,
            'lng' => 16.1550456,
            'description' => 'Nie świeci latarnia przy przejściu dla pieszych.',
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], $overrides), ['Accept' => 'application/json']);
    }

    private function assign(Report $report, User $assignee, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->officer)
            ->postJson("/api/v1/staff/reports/{$report->id}/assign", ['assigned_to_id' => $assignee->id]);
    }

    // --- New report → city office mailbox ----------------------------------------------------

    public function test_new_report_alerts_the_municipal_mailbox(): void
    {
        $id = $this->submit()->assertCreated()->json('data.id');

        Mail::assertQueued(NewReportAlertMail::class, 1);
        Mail::assertQueued(NewReportAlertMail::class, fn (NewReportAlertMail $mail): bool => $mail->hasTo('urzad@example.com')
            && $mail->reportId === $id
            && $mail->categoryName === 'Oświetlenie uliczne'
            && $mail->description === 'Nie świeci latarnia przy przejściu dla pieszych.'
            && abs($mail->lat - 51.2070123) < 1e-7
            && abs($mail->lng - 16.1550456) < 1e-7
            && $mail->photosCount === 2
            && $mail->url === "http://spa.menel.test/reports/{$id}");
        Mail::assertNotQueued(NewReportAlertMail::class, fn (NewReportAlertMail $mail): bool => $mail->hasTo('mieszkaniec@example.com'));
    }

    public function test_no_alert_when_the_municipal_mailbox_is_not_configured(): void
    {
        config(['menel.municipal_alert_email' => null]);

        $this->submit()->assertCreated();

        Mail::assertNothingOutgoing();
    }

    public function test_no_alert_when_the_submission_fails(): void
    {
        $this->submit(['description' => 'za krótko'])->assertUnprocessable();

        Mail::assertNothingOutgoing();
    }

    public function test_report_submitted_event_is_dispatched_with_the_new_report(): void
    {
        Event::fake([ReportSubmitted::class]);

        $id = $this->submit()->assertCreated()->json('data.id');

        Event::assertDispatched(ReportSubmitted::class, fn (ReportSubmitted $event): bool => $event->report->id === $id);
        Event::assertListening(ReportSubmitted::class, SendNewReportAlert::class);
    }

    // --- Assignment → assignee ---------------------------------------------------------------

    public function test_assignment_e_mails_the_assignee(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create([
            'category_id' => $this->category->id,
            'description' => 'Dziura w jezdni na skrzyżowaniu.',
        ]);

        $this->assign($report, $this->assignee)->assertOk();

        Mail::assertQueued(ReportAssignedMail::class, 1);
        Mail::assertQueued(ReportAssignedMail::class, fn (ReportAssignedMail $mail): bool => $mail->hasTo('brygadzista@example.com')
            && $mail->reportId === $report->id
            && $mail->categoryName === 'Oświetlenie uliczne'
            && $mail->statusLabel === 'Przekazane do realizacji'
            && $mail->description === 'Dziura w jezdni na skrzyżowaniu.'
            && $mail->assignedBy === 'Anna Urzędniczka'
            && $mail->url === "http://spa.menel.test/reports/{$report->id}");
    }

    public function test_reassignment_e_mails_the_new_assignee_only(): void
    {
        $report = Report::factory()->assignedTo($this->assignee)->withStatus(ReportStatus::InProgress)->create();
        $newAssignee = User::factory()->officer()->create(['email' => 'nowy@example.com']);

        $this->assign($report, $newAssignee)->assertOk();

        Mail::assertQueued(ReportAssignedMail::class, 1);
        Mail::assertQueued(ReportAssignedMail::class, fn (ReportAssignedMail $mail): bool => $mail->hasTo('nowy@example.com')
            && $mail->statusLabel === 'W realizacji');
    }

    public function test_self_assignment_sends_no_e_mail(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->assign($report, $this->officer, $this->officer)->assertOk();

        Mail::assertNotQueued(ReportAssignedMail::class);
    }

    public function test_failed_assignment_sends_no_e_mail(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Submitted)->create();

        $this->assign($report, $this->assignee)->assertUnprocessable();

        Mail::assertNotQueued(ReportAssignedMail::class);
    }

    public function test_assignment_listener_is_registered(): void
    {
        Event::fake([ReportAssigned::class]);

        Event::assertListening(ReportAssigned::class, SendReportAssignedMail::class);
    }

    // --- Mail content ------------------------------------------------------------------------

    public function test_both_mails_are_queued(): void
    {
        $this->assertContains(ShouldQueue::class, class_implements(NewReportAlertMail::class));
        $this->assertContains(ShouldQueue::class, class_implements(ReportAssignedMail::class));
    }

    public function test_new_report_alert_shows_category_description_location_photos_and_link(): void
    {
        $mail = new NewReportAlertMail(42, 'Oświetlenie uliczne', 'Nie świeci latarnia.', 51.2070123, 16.1550456, 2, 'http://spa.menel.test/reports/42');

        $mail->assertHasSubject('Nowe zgłoszenie #42: Oświetlenie uliczne');
        $mail->assertSeeInHtml('Oświetlenie uliczne');
        $mail->assertSeeInHtml('Nie świeci latarnia.');
        $mail->assertSeeInHtml('51.2070123, 16.1550456');
        $mail->assertSeeInHtml('Zdjęcia: 2');
        $mail->assertSeeInHtml('http://spa.menel.test/reports/42');
        $mail->assertSeeInText('Zobacz zgłoszenie');
    }

    public function test_assignment_mail_shows_who_assigned_status_description_and_link(): void
    {
        $mail = new ReportAssignedMail(7, 'Drogi', 'Przekazane do realizacji', 'Dziura w jezdni.', 'Anna Urzędniczka', 'http://spa.menel.test/reports/7');

        $mail->assertHasSubject('Przypisano Ci zgłoszenie #7: Drogi');
        $mail->assertSeeInHtml('Anna Urzędniczka');
        $mail->assertSeeInHtml('Przekazane do realizacji');
        $mail->assertSeeInHtml('Dziura w jezdni.');
        $mail->assertSeeInHtml('http://spa.menel.test/reports/7');
    }

    public function test_assignment_mail_without_actor_has_a_neutral_sentence(): void
    {
        $mail = new ReportAssignedMail(7, 'Drogi', 'W realizacji', 'Dziura w jezdni.', null, 'http://spa.menel.test/reports/7');

        $mail->assertSeeInOrderInHtml(['Przypisano Ci zgłoszenie', '#7', 'w kategorii', 'Drogi']);
        $mail->assertDontSeeInHtml('przypisał(a)');
    }
}
