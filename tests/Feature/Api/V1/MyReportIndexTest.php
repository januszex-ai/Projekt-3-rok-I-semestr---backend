<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MyReportIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $resident;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resident = User::factory()->create();
    }

    public function test_resident_sees_own_report_details(): void
    {
        $category = Category::factory()->create([
            'name' => 'Oświetlenie uliczne', 'slug' => 'street-lighting', 'icon' => 'lightbulb',
        ]);
        $report = Report::factory()->for($this->resident, 'author')->for($category)->at(51.2101234, 16.1612345)->create([
            'description' => 'Latarnia nie świeci.',
            'created_at' => Carbon::parse('2026-12-01 10:15:00', 'UTC'),
            'updated_at' => Carbon::parse('2026-12-02 08:00:00', 'UTC'),
        ]);
        $report->upvoters()->attach(User::factory()->count(2)->create());

        $this->actingAs($this->resident, 'web')
            ->getJson('/api/v1/me/reports')
            ->assertOk()
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'per_page', 'total']])
            ->assertJsonPath('data', [[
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
                'upvotes_count' => 2,
                'rejection_reason' => null,
                'resolved_at' => null,
                'created_at' => '2026-12-01T10:15:00+00:00',
                'updated_at' => '2026-12-02T08:00:00+00:00',
            ]]);
    }

    public function test_only_own_reports_are_returned(): void
    {
        $own = Report::factory()->for($this->resident, 'author')->count(2)->create();
        Report::factory()->count(3)->create(); // other authors

        $response = $this->actingAs($this->resident, 'web')->getJson('/api/v1/me/reports')->assertOk();

        $this->assertEqualsCanonicalizing($own->pluck('id')->all(), $response->json('data.*.id'));
        $response->assertJsonPath('meta.total', 2);
    }

    public function test_reports_in_every_status_are_returned_including_rejected_with_reason(): void
    {
        foreach (ReportStatus::cases() as $status) {
            Report::factory()->for($this->resident, 'author')->withStatus($status)->create();
        }
        Report::query()->where('status', ReportStatus::Rejected)->update(['rejection_reason' => 'Duplikat zgłoszenia #12.']);

        $response = $this->actingAs($this->resident, 'web')->getJson('/api/v1/me/reports')->assertOk();

        $this->assertEqualsCanonicalizing(
            array_map(fn (ReportStatus $status): string => $status->value, ReportStatus::cases()),
            $response->json('data.*.status'),
        );
        $rejected = collect($response->json('data'))->firstWhere('status', 'rejected');
        $this->assertSame('Duplikat zgłoszenia #12.', $rejected['rejection_reason']);
        $resolved = collect($response->json('data'))->firstWhere('status', 'resolved');
        $this->assertNotNull($resolved['resolved_at']);
    }

    public function test_reports_are_newest_first_and_paginated_by_15(): void
    {
        $reports = collect(range(1, 17))->map(fn (int $day) => Report::factory()->for($this->resident, 'author')->create([
            'created_at' => Carbon::parse('2026-11-01', 'UTC')->addDays($day),
        ]));
        $newestFirst = $reports->sortByDesc('created_at')->pluck('id')->values();

        $this->actingAs($this->resident, 'web')
            ->getJson('/api/v1/me/reports')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('data.*.id', $newestFirst->take(15)->all())
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 17)
            ->assertJsonPath('meta.last_page', 2);

        $this->actingAs($this->resident, 'web')
            ->getJson('/api/v1/me/reports?page=2')
            ->assertOk()
            ->assertJsonPath('data.*.id', $newestFirst->slice(15)->values()->all());
    }

    public function test_user_without_reports_gets_an_empty_list(): void
    {
        Report::factory()->create();

        $this->actingAs($this->resident, 'web')
            ->getJson('/api/v1/me/reports')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_staff_see_only_their_own_reports_too(): void
    {
        $officer = User::factory()->officer()->create();
        $own = Report::factory()->for($officer, 'author')->create();
        Report::factory()->for($this->resident, 'author')->create();

        $this->actingAs($officer, 'web')
            ->getJson('/api/v1/me/reports')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$own->id]);
    }

    public function test_response_contains_no_author_or_staff_fields(): void
    {
        $officer = User::factory()->officer()->create();
        Report::factory()->for($this->resident, 'author')->assignedTo($officer)->create();

        $response = $this->actingAs($this->resident, 'web')->getJson('/api/v1/me/reports')->assertOk();

        $this->assertSame(
            ['id', 'category', 'status', 'description', 'lat', 'lng', 'upvotes_count', 'rejection_reason', 'resolved_at', 'created_at', 'updated_at'],
            array_keys($response->json('data.0')),
        );
    }

    public function test_invalid_page_is_rejected(): void
    {
        $this->actingAs($this->resident, 'web')
            ->getJson('/api/v1/me/reports?page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');

        $this->actingAs($this->resident, 'web')
            ->getJson('/api/v1/me/reports?page=abc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/v1/me/reports')->assertUnauthorized();
    }

    public function test_inactive_user_gets_403(): void
    {
        $inactive = User::factory()->inactive()->create();
        Report::factory()->for($inactive, 'author')->create();

        $this->actingAs($inactive, 'web')
            ->getJson('/api/v1/me/reports')
            ->assertForbidden()
            ->assertJsonMissingPath('data');
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/me/reports.get');

        $this->assertNotNull($operation, 'GET /v1/me/reports is missing from the OpenAPI document');
        $this->assertContains('page', array_column($operation['parameters'], 'name'));
        $this->assertArrayHasKey('200', $operation['responses']);
        $this->assertArrayHasKey('401', $operation['responses']);
        $this->assertArrayHasKey('403', $operation['responses']);
        $this->assertArrayHasKey('422', $operation['responses']);
        $this->assertSame(
            ['id', 'category', 'status', 'description', 'lat', 'lng', 'upvotes_count', 'rejection_reason', 'resolved_at', 'created_at', 'updated_at'],
            $docs->json('components.schemas.MyReportResource.required'),
        );
    }
}
