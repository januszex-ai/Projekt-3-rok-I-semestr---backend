<?php

namespace Tests\Feature\Api\V1\Staff;

use App\Actions\ResolveReport;
use App\Enums\AuditAction;
use App\Enums\PhotoType;
use App\Enums\ReportStatus;
use App\Events\ReportStatusChanged;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\ReportPhoto;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReportResolveTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Event::fake([ReportStatusChanged::class]);
        $this->officer = User::factory()->officer()->create();
    }

    /**
     * Multipart request, as sent by the SPA.
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<JsonResponse>
     */
    private function resolve(Report $report, array $data, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->officer)
            ->post("/api/v1/staff/reports/{$report->id}/resolve", $data, ['Accept' => 'application/json']);
    }

    private function inProgressReport(): Report
    {
        return Report::factory()->assignedTo($this->officer)->create(['status' => ReportStatus::InProgress]);
    }

    private function assertNothingChanged(Report $report, ReportStatus $status): void
    {
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => $status->value, 'resolved_at' => null]);
        $this->assertDatabaseCount('report_photos', 0);
        $this->assertDatabaseCount('report_comments', 0);
        $this->assertDatabaseCount('report_status_changes', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        Event::assertNotDispatched(ReportStatusChanged::class);
    }

    public function test_staff_can_resolve_a_report_in_progress_with_a_photo_and_comment(): void
    {
        Carbon::setTestNow('2026-12-09 14:30:00');
        $report = $this->inProgressReport();

        $this->resolve($report, [
            'photo' => UploadedFile::fake()->image('fixed.png', 640, 480),
            'comment' => '  Latarnia naprawiona, wymieniono oprawę.  ',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.resolved_at', '2026-12-09T14:30:00+00:00')
            ->assertJsonStructure(['data' => ['id', 'status', 'author' => ['id', 'name', 'email'], 'assignee', 'upvotes_count', 'resolved_at']]);

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => 'resolved', 'resolved_at' => '2026-12-09 14:30:00']);

        $photo = ReportPhoto::query()->sole();
        $this->assertSame($report->id, $photo->report_id);
        $this->assertSame(PhotoType::AfterFix, $photo->type);
        $this->assertSame($this->officer->id, $photo->uploaded_by);
        $this->assertMatchesRegularExpression("#^reports/{$report->id}/[0-9a-f-]{36}\\.jpg$#", $photo->path);
        Storage::disk('public')->assertExists($photo->path);
        $this->assertSame('image/jpeg', Storage::disk('public')->mimeType($photo->path)); // re-encoded like B033

        $comment = ReportComment::query()->sole();
        $this->assertSame($report->id, $comment->report_id);
        $this->assertSame($this->officer->id, $comment->author_id);
        $this->assertSame('Latarnia naprawiona, wymieniono oprawę.', $comment->body);

        $this->assertDatabaseHas('report_status_changes', [
            'report_id' => $report->id,
            'old_status' => 'in_progress',
            'new_status' => 'resolved',
            'actor_id' => $this->officer->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditAction::ReportStatusChanged->value,
            'subject_type' => 'report',
            'subject_id' => $report->id,
            'actor_id' => $this->officer->id,
        ]);
        Event::assertDispatched(ReportStatusChanged::class, fn (ReportStatusChanged $event): bool => $event->report->is($report)
            && $event->oldStatus === ReportStatus::InProgress
            && $event->newStatus === ReportStatus::Resolved
            && $event->actor?->is($this->officer) === true);
    }

    public function test_comment_is_optional(): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg')])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        $this->assertDatabaseCount('report_photos', 1);
        $this->assertDatabaseCount('report_comments', 0);
    }

    public function test_blank_comment_is_not_saved(): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg'), 'comment' => '   '])->assertOk();

        $this->assertDatabaseCount('report_comments', 0);
    }

    public function test_public_report_lists_after_fix_photos_separately_and_the_comment_as_urzad(): void
    {
        $report = $this->inProgressReport();
        $before = ReportPhoto::factory()->for($report)->create();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg'), 'comment' => 'Naprawione.'])->assertOk();
        $after = ReportPhoto::query()->where('type', PhotoType::AfterFix)->sole();

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.photos', [
                ['id' => $before->id, 'type' => 'report', 'url' => Storage::disk('public')->url($before->path)],
            ])
            ->assertJsonPath('data.after_fix_photos', [
                ['id' => $after->id, 'type' => 'after_fix', 'url' => Storage::disk('public')->url($after->path)],
            ])
            ->assertJsonPath('data.history.*.status', ['resolved']);

        $this->getJson("/api/v1/reports/{$report->id}/comments")
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Naprawione.')
            ->assertJsonPath('data.0.author', 'Urząd');
    }

    public function test_admin_and_officers_other_than_the_assignee_can_resolve(): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg')], User::factory()->admin()->create())
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');
    }

    public function test_missing_photo_is_rejected(): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['comment' => 'Naprawione.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertNothingChanged($report, ReportStatus::InProgress);
    }

    /**
     * @return array<string, array{Closure(): mixed}>
     */
    public static function invalidPhotos(): array
    {
        return [
            'pdf document' => [fn () => UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf')],
            'gif image' => [fn () => UploadedFile::fake()->image('animation.gif')],
            'text file renamed to .jpg' => [fn () => UploadedFile::fake()->createWithContent('photo.jpg', 'this is not an image')],
            'larger than 5 MB' => [fn () => UploadedFile::fake()->image('huge.jpg')->size(5 * 1024 + 1)],
            'not a file' => [fn () => 'photo.jpg'],
            'broken image with a valid signature' => [fn () => UploadedFile::fake()->createWithContent('broken.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\x00garbage", 64))],
        ];
    }

    /**
     * @param  Closure(): mixed  $photo
     */
    #[DataProvider('invalidPhotos')]
    public function test_invalid_photo_is_rejected(Closure $photo): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['photo' => $photo()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');

        $this->assertNothingChanged($report, ReportStatus::InProgress);
    }

    public function test_comment_longer_than_2000_characters_is_rejected(): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg'), 'comment' => str_repeat('a', 2001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('comment');

        $this->assertNothingChanged($report, ReportStatus::InProgress);
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function wrongStatuses(): array
    {
        return [
            'submitted' => [ReportStatus::Submitted],
            'accepted' => [ReportStatus::Accepted],
            'assigned' => [ReportStatus::Assigned],
            'resolved' => [ReportStatus::Resolved],
            'rejected' => [ReportStatus::Rejected],
        ];
    }

    #[DataProvider('wrongStatuses')]
    public function test_report_not_in_progress_cannot_be_resolved(ReportStatus $status): void
    {
        $report = Report::factory()->withStatus($status)->create();
        $resolvedAt = $report->resolved_at?->toDateTimeString();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg'), 'comment' => 'Naprawione.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('reports', ['id' => $report->id, 'status' => $status->value, 'resolved_at' => $resolvedAt]);
        $this->assertDatabaseCount('report_photos', 0);
        $this->assertDatabaseCount('report_comments', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        Event::assertNotDispatched(ReportStatusChanged::class);
    }

    public function test_everything_is_rolled_back_and_the_file_removed_when_saving_fails(): void
    {
        $report = $this->inProgressReport();
        ReportComment::creating(function (): void {
            throw new RuntimeException('comment write failed');
        });

        try {
            $this->app->make(ResolveReport::class)->handle($report, $this->officer, UploadedFile::fake()->image('fixed.jpg'), 'Naprawione.');
            $this->fail('Expected the comment write to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame('comment write failed', $e->getMessage());
        }

        $this->assertNothingChanged($report, ReportStatus::InProgress);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_resident_is_forbidden(): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg')], $report->author)
            ->assertForbidden();

        $this->assertNothingChanged($report, ReportStatus::InProgress);
    }

    public function test_inactive_officer_is_forbidden(): void
    {
        $report = $this->inProgressReport();

        $this->resolve($report, ['photo' => UploadedFile::fake()->image('fixed.jpg')], User::factory()->officer()->inactive()->create())
            ->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $report = $this->inProgressReport();

        $this->post("/api/v1/staff/reports/{$report->id}/resolve", ['photo' => UploadedFile::fake()->image('fixed.jpg')], ['Accept' => 'application/json'])
            ->assertUnauthorized();
    }

    public function test_unknown_report_is_not_found(): void
    {
        $this->actingAs($this->officer)
            ->post('/api/v1/staff/reports/999999/resolve', ['photo' => UploadedFile::fake()->image('fixed.jpg')], ['Accept' => 'application/json'])
            ->assertNotFound();
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/staff/reports/{report}/resolve.post');

        $this->assertNotNull($operation, 'POST /v1/staff/reports/{report}/resolve is missing from the OpenAPI document');
        foreach (['200', '401', '403', '404', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertArrayHasKey('multipart/form-data', $operation['requestBody']['content']);
        $this->assertContains('after_fix_photos', $docs->json('components.schemas.ReportResource.required'));
    }
}
