<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HeatmapTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/admin/stats/heatmap';

    private User $admin;

    private Category $roads;

    private Category $lighting;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->roads = Category::factory()->create();
        $this->lighting = Category::factory()->create();
    }

    private function report(float $lat, float $lng, ReportStatus $status = ReportStatus::Submitted, ?Category $category = null, string $createdAt = '2026-12-05 12:00:00'): Report
    {
        return Report::factory()->at($lat, $lng)->withStatus($status)->create([
            'category_id' => ($category ?? $this->roads)->id,
            'created_at' => Carbon::parse($createdAt, 'UTC'),
        ]);
    }

    /**
     * @return list<array{lat: float, lng: float}>
     */
    private function points(string $query = ''): array
    {
        return $this->actingAs($this->admin)->getJson(self::URL.$query)->assertOk()->json('data');
    }

    public function test_admin_gets_locations_of_non_rejected_reports_newest_first(): void
    {
        $this->report(51.2000001, 16.1000001, ReportStatus::Submitted, createdAt: '2026-12-01 10:00:00');
        $this->report(51.2100002, 16.1600002, ReportStatus::InProgress, createdAt: '2026-12-02 10:00:00');
        $this->report(51.2200003, 16.1700003, ReportStatus::Resolved, createdAt: '2026-12-03 10:00:00');
        $this->report(51.2300004, 16.1800004, ReportStatus::Rejected, createdAt: '2026-12-04 10:00:00');

        $this->actingAs($this->admin)
            ->getJson(self::URL)
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ['lat' => 51.2200003, 'lng' => 16.1700003],
                    ['lat' => 51.2100002, 'lng' => 16.1600002],
                    ['lat' => 51.2000001, 'lng' => 16.1000001],
                ],
                'meta' => ['count' => 3, 'limit' => 5000, 'truncated' => false],
            ]);
    }

    public function test_every_non_rejected_status_is_included(): void
    {
        foreach (ReportStatus::cases() as $status) {
            $this->report(51.2, 16.15, $status);
        }

        $this->actingAs($this->admin)
            ->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('meta.count', count(ReportStatus::cases()) - 1);
    }

    public function test_category_filter(): void
    {
        $this->report(51.20, 16.10, category: $this->roads);
        $this->report(51.21, 16.11, category: $this->lighting);

        $this->assertSame([['lat' => 51.21, 'lng' => 16.11]], $this->points("?category_id={$this->lighting->id}"));
    }

    public function test_date_filters_are_inclusive_days_in_utc(): void
    {
        $this->report(51.20, 16.10, createdAt: '2026-11-30 23:59:59');
        $this->report(51.21, 16.11, createdAt: '2026-12-01 00:00:00');
        $this->report(51.22, 16.12, createdAt: '2026-12-03 23:59:59');
        $this->report(51.23, 16.13, createdAt: '2026-12-04 00:00:00');

        $this->assertSame(
            [['lat' => 51.22, 'lng' => 16.12], ['lat' => 51.21, 'lng' => 16.11]],
            $this->points('?from=2026-12-01&to=2026-12-03'),
        );
        $this->assertCount(3, $this->points('?from=2026-12-01'));
        $this->assertCount(3, $this->points('?to=2026-12-03'));
    }

    public function test_filters_combine(): void
    {
        $this->report(51.20, 16.10, category: $this->lighting, createdAt: '2026-12-02 10:00:00');
        $this->report(51.21, 16.11, category: $this->roads, createdAt: '2026-12-02 10:00:00');
        $this->report(51.22, 16.12, category: $this->lighting, createdAt: '2026-11-02 10:00:00');
        $this->report(51.23, 16.13, ReportStatus::Rejected, $this->lighting, '2026-12-02 10:00:00');

        $this->assertSame(
            [['lat' => 51.2, 'lng' => 16.1]],
            $this->points("?category_id={$this->lighting->id}&from=2026-12-01&to=2026-12-31"),
        );
    }

    public function test_points_are_capped_and_the_oldest_are_left_out(): void
    {
        config(['menel.heatmap_point_limit' => 2]);
        $this->report(51.20, 16.10, createdAt: '2026-12-01 10:00:00');
        $this->report(51.21, 16.11, createdAt: '2026-12-02 10:00:00');
        $this->report(51.22, 16.12, createdAt: '2026-12-03 10:00:00');

        $this->actingAs($this->admin)
            ->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('data', [['lat' => 51.22, 'lng' => 16.12], ['lat' => 51.21, 'lng' => 16.11]])
            ->assertJsonPath('meta', ['count' => 2, 'limit' => 2, 'truncated' => true]);
    }

    public function test_exactly_the_limit_is_not_truncated(): void
    {
        config(['menel.heatmap_point_limit' => 2]);
        $this->report(51.20, 16.10);
        $this->report(51.21, 16.11);

        $this->actingAs($this->admin)
            ->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('meta', ['count' => 2, 'limit' => 2, 'truncated' => false]);
    }

    public function test_no_reports_returns_an_empty_list(): void
    {
        $this->actingAs($this->admin)
            ->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['count' => 0, 'limit' => 5000, 'truncated' => false]]);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function invalidFilters(): array
    {
        return [
            'unknown category' => ['category_id=999999', ['category_id']],
            'category not a number' => ['category_id=abc', ['category_id']],
            'from in wrong format' => ['from=01-12-2026', ['from']],
            'to before from' => ['from=2026-12-10&to=2026-12-01', ['to']],
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_are_rejected(string $query, array $errors): void
    {
        $this->actingAs($this->admin)
            ->getJson(self::URL."?{$query}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }

    public function test_officer_is_forbidden(): void
    {
        $this->actingAs(User::factory()->officer()->create())->getJson(self::URL)->assertForbidden();
    }

    public function test_resident_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->getJson(self::URL)->assertForbidden();
    }

    public function test_inactive_admin_is_forbidden(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create())->getJson(self::URL)->assertForbidden();
    }

    public function test_guest_is_unauthenticated(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/admin/stats/heatmap.get');

        $this->assertNotNull($operation, 'GET /v1/admin/stats/heatmap is missing from the OpenAPI document');
        foreach (['200', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertEqualsCanonicalizing(['category_id', 'from', 'to'], array_column($operation['parameters'], 'name'));
        $this->assertSame(['lat', 'lng'], $docs->json('components.schemas.HeatmapPointResource.required'));
        $this->assertEqualsCanonicalizing(
            ['count', 'limit', 'truncated'],
            array_keys($operation['responses']['200']['content']['application/json']['schema']['properties']['meta']['properties'] ?? []),
        );
    }
}
