<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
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
            ['id', 'category', 'status', 'description', 'lat', 'lng', 'upvotes_count', 'has_upvoted', 'is_following', 'photos', 'created_at'],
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
            ['id', 'category', 'status', 'description', 'lat', 'lng', 'upvotes_count', 'has_upvoted', 'is_following', 'photos', 'created_at'],
            $response->json('components.schemas.ReportResource.required'),
        );
    }
}
