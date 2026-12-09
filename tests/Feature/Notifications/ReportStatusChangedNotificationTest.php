<?php

namespace Tests\Feature\Notifications;

use App\Actions\ChangeReportStatus;
use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Listeners\SendReportStatusChangedNotifications;
use App\Mail\ReportStatusChangedMail;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportStatusChangedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class ReportStatusChangedNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private Report $report;

    protected function setUp(): void
    {
        parent::setUp();

        config(['menel.frontend_url' => 'http://spa.menel.test']);
        $this->officer = User::factory()->officer()->create();
        $category = Category::factory()->create(['name' => 'Oświetlenie uliczne']);
        $this->report = Report::factory()->for($category)->create();
        // The author follows their own report (like after POST /reports).
        $this->report->followers()->attach($this->report->author_id);
    }

    private function changeStatus(ReportStatus $status, ?User $actor = null, ?string $reason = null): void
    {
        $this->app->make(ChangeReportStatus::class)->handle($this->report, $status, $actor ?? $this->officer, $reason);
    }

    public function test_every_follower_is_notified_once_and_the_actor_is_not(): void
    {
        Notification::fake();
        $follower = User::factory()->create();
        $actorFollowing = $this->officer;
        $this->report->followers()->attach([$follower->id, $actorFollowing->id]);
        $inactive = User::factory()->inactive()->create();
        $this->report->followers()->attach($inactive->id);
        $stranger = User::factory()->create();

        $this->changeStatus(ReportStatus::Accepted, $actorFollowing);

        foreach ([$this->report->author, $follower] as $user) {
            Notification::assertSentToTimes($user, ReportStatusChangedNotification::class, 1);
            Notification::assertSentTo($user, ReportStatusChangedNotification::class, fn (ReportStatusChangedNotification $notification, array $channels): bool => $channels === ['database', 'mail']
                && $notification->reportId === $this->report->id
                && $notification->categoryName === 'Oświetlenie uliczne'
                && $notification->oldStatus === ReportStatus::Submitted
                && $notification->newStatus === ReportStatus::Accepted);
        }
        Notification::assertNotSentTo($actorFollowing, ReportStatusChangedNotification::class);
        Notification::assertNotSentTo($inactive, ReportStatusChangedNotification::class);
        Notification::assertNotSentTo($stranger, ReportStatusChangedNotification::class);
        Notification::assertCount(2);
    }

    public function test_each_status_change_sends_its_own_notification(): void
    {
        Notification::fake();

        $this->changeStatus(ReportStatus::Accepted);
        $this->changeStatus(ReportStatus::Rejected, reason: 'Teren prywatny.');

        Notification::assertSentToTimes($this->report->author, ReportStatusChangedNotification::class, 2);
        Notification::assertSentTo($this->report->author, ReportStatusChangedNotification::class, fn (ReportStatusChangedNotification $notification): bool => $notification->newStatus === ReportStatus::Rejected
            && $notification->reason === 'Teren prywatny.');
    }

    public function test_nothing_is_sent_when_the_report_has_no_other_followers(): void
    {
        Notification::fake();
        $this->report->followers()->detach();

        $this->changeStatus(ReportStatus::Accepted);

        Notification::assertNothingSent();
    }

    public function test_nothing_is_sent_when_the_status_change_is_rolled_back(): void
    {
        Notification::fake();

        try {
            // Invalid transition: ChangeReportStatus throws inside its transaction.
            $this->changeStatus(ReportStatus::Resolved);
        } catch (ValidationException) {
        }

        Notification::assertNothingSent();
    }

    public function test_notification_is_stored_and_mailed(): void
    {
        $follower = User::factory()->create(['email' => 'obserwator@example.com', 'name' => 'Ola Obserwator']);
        $this->report->followers()->attach($follower->id);

        $this->changeStatus(ReportStatus::Accepted);

        $stored = $follower->notifications()->sole();
        $this->assertSame(ReportStatusChangedNotification::class, $stored->type);
        $this->assertSame([
            'report_id' => $this->report->id,
            'category' => 'Oświetlenie uliczne',
            'old_status' => 'submitted',
            'new_status' => 'accepted',
            'status_label' => 'Przyjęte',
            'reason' => null,
            'url' => "http://spa.menel.test/reports/{$this->report->id}",
        ], $stored->data);
        $this->assertNull($stored->read_at);

        // MAIL_MAILER=array (phpunit.xml) keeps the real, rendered messages. Mail::fake() cannot be used here:
        // the notification mail channel sends the Mailable's rendered view, which the fake ignores.
        $messages = collect(Mail::mailer('array')->getSymfonyTransport()->messages());
        $this->assertCount(2, $messages); // the author and the follower
        $mail = $messages->first(fn ($sent): bool => $sent->getEnvelope()->getRecipients()[0]->getAddress() === 'obserwator@example.com');
        $this->assertNotNull($mail);
        $email = $mail->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame("Zgłoszenie #{$this->report->id}: Przyjęte", $email->getSubject());
        $this->assertStringContainsString('Oświetlenie uliczne', (string) $email->getHtmlBody());
        $this->assertStringContainsString("http://spa.menel.test/reports/{$this->report->id}", (string) $email->getHtmlBody());
    }

    public function test_mail_shows_category_polish_status_label_reason_and_link(): void
    {
        $mail = new ReportStatusChangedMail(42, 'Oświetlenie uliczne', 'Odrzucone', 'Teren prywatny.', 'http://spa.menel.test/reports/42');

        $mail->assertHasSubject('Zgłoszenie #42: Odrzucone');
        $mail->assertSeeInHtml('Oświetlenie uliczne');
        $mail->assertSeeInHtml('Odrzucone');
        $mail->assertSeeInHtml('Teren prywatny.');
        $mail->assertSeeInHtml('http://spa.menel.test/reports/42');
        $mail->assertSeeInText('Zobacz zgłoszenie');
    }

    public function test_mail_without_reason_has_no_reason_line(): void
    {
        $mail = new ReportStatusChangedMail(7, 'Znaki drogowe', 'W realizacji', null, 'http://spa.menel.test/reports/7');

        $mail->assertSeeInHtml('W realizacji');
        $mail->assertDontSeeInHtml('Powód');
    }

    /**
     * @return array<string, array{ReportStatus, string}>
     */
    public static function labels(): array
    {
        return [
            'submitted' => [ReportStatus::Submitted, 'Zgłoszone'],
            'accepted' => [ReportStatus::Accepted, 'Przyjęte'],
            'assigned' => [ReportStatus::Assigned, 'Przekazane do realizacji'],
            'in_progress' => [ReportStatus::InProgress, 'W realizacji'],
            'resolved' => [ReportStatus::Resolved, 'Rozwiązane'],
            'rejected' => [ReportStatus::Rejected, 'Odrzucone'],
        ];
    }

    #[DataProvider('labels')]
    public function test_status_labels_are_polish(ReportStatus $status, string $label): void
    {
        $this->assertSame($label, $status->label());
    }

    public function test_listener_is_registered_once_for_the_event(): void
    {
        $this->assertSame(
            1,
            collect(Event::getRawListeners()[ReportStatusChanged::class] ?? [])
                ->filter(fn ($listener): bool => str_starts_with((string) (is_array($listener) ? $listener[0] : $listener), SendReportStatusChangedNotifications::class))
                ->count(),
        );

        Event::fake();
        Event::assertListening(ReportStatusChanged::class, SendReportStatusChangedNotifications::class);
    }

    public function test_listener_and_notification_are_queued(): void
    {
        $this->assertContains(ShouldQueue::class, class_implements(SendReportStatusChangedNotifications::class));
        $this->assertContains(ShouldQueue::class, class_implements(ReportStatusChangedNotification::class));

        Queue::fake();
        $this->changeStatus(ReportStatus::Accepted);

        Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === SendReportStatusChangedNotifications::class);
    }
}
