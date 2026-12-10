<?php

namespace Tests\Feature\Api\V1;

use App\Actions\ChangeReportStatus;
use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\ReportStatusChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_public_report_details(): void
    {
        $category = Category::factory()->create([
            'name' => 'Oświetlenie uliczne', 'slug' => 'street-lighting', 'icon' => 'lightbulb',
        ]);
        $report = Report::factory()->for($category)->at(51.2101234, 16.1612345)->create([
            'description' => 'Latarnia nie świeci.',
            'created_at' => Carbon::parse('2026-12-01 10:15:00', 'UTC'),
        ]);

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $report->id,
                    'category' => [
                        'id' => $category->id,
                        'name' => 'Oświetlenie uliczne',
                        'slug' => 'street-lighting',
                        'icon' => 'lightbulb',
                    ],
                    'status' => 'submitted',
                    'description' => 'Latarnia nie świeci.',
                    'lat' => 51.2101234,
                    'lng' => 16.1612345,
                    'upvotes_count' => 0,
                    'has_upvoted' => false,
                    'is_following' => false,
                    'photos' => [],
                    'after_fix_photos' => [],
                    'history' => [],
                    'created_at' => '2026-12-01T10:15:00+00:00',
                ],
            ]);
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function publicStatuses(): array
    {
        return [
            'submitted' => [ReportStatus::Submitted],
            'accepted' => [ReportStatus::Accepted],
            'assigned' => [ReportStatus::Assigned],
            'in_progress' => [ReportStatus::InProgress],
            'resolved' => [ReportStatus::Resolved],
        ];
    }

    #[DataProvider('publicStatuses')]
    public function test_every_non_rejected_status_is_public(ReportStatus $status): void
    {
        $report = Report::factory()->withStatus($status)->create();

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.status', $status->value);
    }

    public function test_rejected_report_returns_404_for_guests(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Rejected)->create();

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertNotFound()
            ->assertJsonMissingPath('data');
    }

    public function test_rejected_report_returns_404_for_signed_in_users_too(): void
    {
        $author = User::factory()->create();
        $report = Report::factory()->for($author, 'author')->withStatus(ReportStatus::Rejected)->create();

        // Even the author: their own reports (incl. rejected) are listed by /me/reports (B063).
        $this->actingAs($author)->getJson("/api/v1/reports/{$report->id}")->assertNotFound();
    }

    public function test_unknown_or_non_numeric_id_returns_404(): void
    {
        $this->getJson('/api/v1/reports/999999')->assertNotFound();
        $this->getJson('/api/v1/reports/abc')->assertNotFound();
    }

    public function test_response_contains_no_author_fields(): void
    {
        $author = User::factory()->create(['name' => 'Anna Tajna', 'email' => 'anna.tajna@example.com']);
        $report = Report::factory()->for($author, 'author')->create();

        $response = $this->getJson("/api/v1/reports/{$report->id}")->assertOk();

        $this->assertSame(
            ['id', 'category', 'status', 'description', 'lat', 'lng', 'upvotes_count', 'has_upvoted', 'is_following', 'photos', 'after_fix_photos', 'history', 'created_at'],
            array_keys($response->json('data')),
        );
        foreach (['author', 'author_id', 'assignee', 'assigned_to_id', 'user', 'email'] as $field) {
            $response->assertJsonMissingPath("data.{$field}");
        }
        $this->assertStringNotContainsString('anna.tajna@example.com', $response->getContent());
        $this->assertStringNotContainsString('Anna Tajna', $response->getContent());
    }

    public function test_endpoint_is_documented_in_openapi(): void
    {
        $this->app['env'] = 'local';

        $response = $this->getJson('/docs/api.json')->assertOk();
        $operation = $response->json('paths./v1/reports/{report}.get');

        $this->assertNotNull($operation, 'GET /v1/reports/{report} is missing from the OpenAPI document');
        $this->assertSame([], $operation['security']);
        $this->assertSame('report', $operation['parameters'][0]['name']);
        $this->assertSame('path', $operation['parameters'][0]['in']);
        $this->assertArrayHasKey('200', $operation['responses']);
        $this->assertArrayHasKey('404', $operation['responses']);
        $this->assertSame(
            ['id', 'category', 'status', 'description', 'lat', 'lng', 'upvotes_count', 'has_upvoted', 'is_following', 'photos', 'after_fix_photos', 'history', 'created_at'],
            $response->json('components.schemas.ReportResource.required'),
        );
        $this->assertSame(
            ['status', 'changed_at'],
            $response->json('components.schemas.ReportStatusHistoryResource.required'),
        );
    }

    public function test_history_lists_status_changes_oldest_first(): void
    {
        $officer = User::factory()->officer()->create();
        $changeStatus = $this->app->make(ChangeReportStatus::class);

        Carbon::setTestNow('2026-12-01 10:00:00');
        $report = Report::factory()->create();
        $report->statusChanges()->create(['old_status' => null, 'new_status' => ReportStatus::Submitted, 'actor_id' => $report->author_id]);

        Carbon::setTestNow('2026-12-02 08:30:00');
        $changeStatus->handle($report, ReportStatus::Accepted, $officer);

        Carbon::setTestNow('2026-12-03 12:45:00');
        $changeStatus->handle($report->refresh(), ReportStatus::Assigned, $officer);
        Carbon::setTestNow();

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.history', [
                ['status' => 'submitted', 'changed_at' => '2026-12-01T10:00:00+00:00'],
                ['status' => 'accepted', 'changed_at' => '2026-12-02T08:30:00+00:00'],
                ['status' => 'assigned', 'changed_at' => '2026-12-03T12:45:00+00:00'],
            ]);
    }

    public function test_history_is_ordered_by_date_not_by_insertion_and_by_id_within_the_same_second(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::InProgress)->create();
        // Inserted out of chronological order on purpose.
        $this->historyRow($report, ReportStatus::Assigned, '2026-12-03 09:00:00');
        $this->historyRow($report, ReportStatus::Submitted, '2026-12-01 09:00:00');
        $this->historyRow($report, ReportStatus::Accepted, '2026-12-03 09:00:00'); // same second as "assigned", but inserted later
        $this->historyRow($report, ReportStatus::InProgress, '2026-12-04 09:00:00');

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.history.*.status', ['submitted', 'assigned', 'accepted', 'in_progress']);
    }

    public function test_history_contains_no_actor_data(): void
    {
        $officer = User::factory()->officer()->create(['name' => 'Jan Urzędnik', 'email' => 'jan.urzednik@example.com']);
        $report = Report::factory()->create();
        $this->app->make(ChangeReportStatus::class)->handle($report, ReportStatus::Accepted, $officer);

        $response = $this->getJson("/api/v1/reports/{$report->id}")->assertOk();

        $this->assertCount(1, $response->json('data.history'));
        foreach ($response->json('data.history') as $entry) {
            $this->assertSame(['status', 'changed_at'], array_keys($entry));
        }
        $this->assertStringNotContainsString('Jan Urzędnik', $response->getContent());
        $this->assertStringNotContainsString('jan.urzednik@example.com', $response->getContent());
        $this->assertStringNotContainsString('actor', $response->getContent());
    }

    private function historyRow(Report $report, ReportStatus $status, string $at): void
    {
        $change = new ReportStatusChange(['old_status' => null, 'new_status' => $status, 'actor_id' => $report->author_id]);
        $change->report()->associate($report);
        $change->created_at = Carbon::parse($at, 'UTC');
        $change->save();
    }
}
