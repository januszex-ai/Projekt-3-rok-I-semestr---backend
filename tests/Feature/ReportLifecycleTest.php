<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * End-to-end check that roles and statuses work together (B067, PPSI2 automated tests).
 *
 * Unlike the per-endpoint tests, nothing here is faked except the storage disk: every step goes through
 * the real HTTP API as the user who would perform it, events and queued notifications run for real
 * (QUEUE_CONNECTION=sync, MAIL_MAILER=array in phpunit.xml), and followers read the result through
 * their own notification endpoint.
 */
class ReportLifecycleTest extends TestCase
{
    use RefreshDatabase;

    /** All of Legnica, in the `minLng,minLat,maxLng,maxLat` order of GET /reports. */
    private const LEGNICA_BBOX = '16.05,51.15,16.28,51.26';

    private Category $category;

    private User $author;

    private User $follower;

    private User $bystander;

    private User $officer;

    private User $assignee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->category = Category::factory()->create(['name' => 'Oświetlenie uliczne']);
        $this->author = User::factory()->create(['email' => 'autor@example.com']);
        $this->follower = User::factory()->create(['email' => 'obserwator@example.com']);
        $this->bystander = User::factory()->create(['email' => 'sasiad@example.com']);
        $this->officer = User::factory()->officer()->create(['email' => 'urzednik@example.com']);
        $this->assignee = User::factory()->officer()->create(['email' => 'brygadzista@example.com']);
    }

    public function test_report_goes_from_submission_to_resolution_and_followers_are_notified(): void
    {
        // 1. A resident submits a report with a photo; it starts as `submitted` and the author follows it.
        $reportId = $this->submitReport();

        $this->getJson("/api/v1/reports/{$reportId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonCount(1, 'data.photos');
        $this->assertSame([$reportId], $this->publicMapIds());

        // 2. Another resident follows the report.
        $this->actingAs($this->follower)
            ->postJson("/api/v1/reports/{$reportId}/follow")
            ->assertSuccessful();

        // Forbidden: a resident, even the author, cannot change the status.
        $this->actingAs($this->author)
            ->patchJson("/api/v1/staff/reports/{$reportId}/status", ['status' => 'accepted'])
            ->assertForbidden();
        // Forbidden: a status that skips steps of the workflow.
        $this->changeStatus($reportId, 'in_progress', $this->officer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        // Forbidden: resolving before the work has started.
        $this->resolve($reportId, $this->officer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        $this->assertReportStatus($reportId, 'submitted');

        // 3. An officer accepts the report.
        $this->changeStatus($reportId, 'accepted', $this->officer)
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        // 4. The officer assigns it to a colleague.
        $this->actingAs($this->officer)
            ->postJson("/api/v1/staff/reports/{$reportId}/assign", ['assigned_to_id' => $this->assignee->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.assignee.id', $this->assignee->id);

        // Forbidden: a resident cannot assign either.
        $this->actingAs($this->author)
            ->postJson("/api/v1/staff/reports/{$reportId}/assign", ['assigned_to_id' => $this->officer->id])
            ->assertForbidden();

        // 5. The assignee starts the work.
        $this->changeStatus($reportId, 'in_progress', $this->assignee)
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        // Forbidden: `resolved` is reachable only through the resolve endpoint (with a photo).
        $this->changeStatus($reportId, 'resolved', $this->assignee)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        // Forbidden: a resident cannot resolve.
        $this->resolve($reportId, $this->author)->assertForbidden();

        // 6. The assignee resolves it with an after-fix photo and a note for residents.
        $this->resolve($reportId, $this->assignee, 'Wymieniono oprawę lampy.')
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        // Final status: no transition is allowed anymore.
        $this->changeStatus($reportId, 'accepted', $this->officer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        // The public sees the whole story: status, both photos, full history and the office's comment.
        $this->getJson("/api/v1/reports/{$reportId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonCount(1, 'data.photos')
            ->assertJsonCount(1, 'data.after_fix_photos')
            ->assertJsonPath('data.history.*.status', ['submitted', 'accepted', 'assigned', 'in_progress', 'resolved']);
        $this->getJson("/api/v1/reports/{$reportId}/comments")
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Wymieniono oprawę lampy.');
        $this->assertDatabaseHas('reports', ['id' => $reportId, 'status' => 'resolved', 'assigned_to_id' => $this->assignee->id]);
        $this->assertDatabaseCount('report_status_changes', 5);
        $this->assertDatabaseCount('audit_logs', 5); // 4 status changes by staff + 1 assignment

        // Resolved reports leave the default map and appear only when asked for.
        $this->assertSame([], $this->publicMapIds());
        $this->assertSame([$reportId], $this->publicMapIds('&status[]=resolved'));

        // Followers (the author and the other resident) got every staff change, in-app and by e-mail.
        $expected = ['accepted', 'assigned', 'in_progress', 'resolved'];
        $this->assertEqualsCanonicalizing($expected, $this->notifiedStatuses($this->author, $reportId));
        $this->assertEqualsCanonicalizing($expected, $this->notifiedStatuses($this->follower, $reportId));
        $this->assertSame([], $this->notifiedStatuses($this->bystander, $reportId));
        $this->assertSame([], $this->notifiedStatuses($this->assignee, $reportId));

        $this->assertSame(4, $this->mailCount('autor@example.com'));
        $this->assertSame(4, $this->mailCount('obserwator@example.com'));
        $this->assertSame(0, $this->mailCount('sasiad@example.com'));
    }

    public function test_rejected_report_disappears_from_the_public_and_the_author_learns_why(): void
    {
        $reportId = $this->submitReport();
        $this->assertSame([$reportId], $this->publicMapIds());

        // A rejection needs a reason.
        $this->changeStatus($reportId, 'rejected', $this->officer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->changeStatus($reportId, 'rejected', $this->officer, 'Teren prywatny, poza zarządem miasta.')
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        // Never public: not on the map (not even when asked for), no details page.
        $this->assertSame([], $this->publicMapIds());
        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA_BBOX.'&status[]=rejected')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status.0']);
        $this->getJson("/api/v1/reports/{$reportId}")->assertNotFound();

        // Final: it cannot be reopened.
        $this->changeStatus($reportId, 'accepted', $this->officer)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
        $this->assertReportStatus($reportId, 'rejected');

        // The author still sees it in their own list and got the reason.
        $this->actingAs($this->author)
            ->getJson('/api/v1/me/reports')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reportId)
            ->assertJsonPath('data.0.status', 'rejected');
        $this->actingAs($this->author)
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.new_status', 'rejected')
            ->assertJsonPath('data.0.data.reason', 'Teren prywatny, poza zarządem miasta.');
    }

    private function submitReport(): int
    {
        $response = $this->actingAs($this->author)->post('/api/v1/reports', [
            'category_id' => $this->category->id,
            'lat' => 51.2070,
            'lng' => 16.1550,
            'description' => 'Nie świeci latarnia przy przejściu dla pieszych.',
            'photos' => [UploadedFile::fake()->image('latarnia.jpg', 800, 600)],
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.is_following', true);

        return (int) $response->json('data.id');
    }

    private function changeStatus(int $reportId, string $status, User $as, ?string $reason = null): TestResponse
    {
        return $this->actingAs($as)->patchJson(
            "/api/v1/staff/reports/{$reportId}/status",
            array_filter(['status' => $status, 'reason' => $reason], fn (?string $value): bool => $value !== null),
        );
    }

    private function resolve(int $reportId, User $as, ?string $comment = null): TestResponse
    {
        return $this->actingAs($as)->post(
            "/api/v1/staff/reports/{$reportId}/resolve",
            array_filter(['photo' => UploadedFile::fake()->image('naprawione.jpg'), 'comment' => $comment]),
            ['Accept' => 'application/json'],
        );
    }

    private function assertReportStatus(int $reportId, string $status): void
    {
        $this->assertDatabaseHas('reports', ['id' => $reportId, 'status' => $status]);
    }

    /**
     * IDs on the public map of the whole city, as a guest sees it.
     *
     * @return list<int>
     */
    private function publicMapIds(string $query = ''): array
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/v1/reports?bbox='.self::LEGNICA_BBOX.$query)
            ->assertOk()
            ->json('data.*.id');
    }

    /**
     * New statuses the user was notified about for the report, read through their own notification list.
     *
     * @return list<string>
     */
    private function notifiedStatuses(User $user, int $reportId): array
    {
        $notifications = $this->actingAs($user)
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->json('data');

        return collect($notifications)
            ->where('data.report_id', $reportId)
            ->pluck('data.new_status')
            ->values()
            ->all();
    }

    private function mailCount(string $address): int
    {
        return collect(Mail::mailer('array')->getSymfonyTransport()->messages())
            ->filter(fn ($sent): bool => $sent->getEnvelope()->getRecipients()[0]->getAddress() === $address)
            ->count();
    }
}
