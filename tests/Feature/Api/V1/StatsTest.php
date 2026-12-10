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

class StatsTest extends TestCase
{
    use RefreshDatabase;

    private Category $roads;

    private Category $lighting;

    private Category $benches;

    private Category $retired;

    protected function setUp(): void
    {
        parent::setUp();

        $this->roads = Category::factory()->create(['name' => 'Drogi', 'slug' => 'drogi', 'icon' => 'construction']);
        $this->lighting = Category::factory()->create(['name' => 'Oświetlenie', 'slug' => 'oswietlenie', 'icon' => 'lightbulb']);
        $this->benches = Category::factory()->create(['name' => 'Ławki', 'slug' => 'lawki', 'icon' => 'armchair']); // active, no reports
        $this->retired = Category::factory()->inactive()->create(['name' => 'Stara kategoria', 'slug' => 'stara']);
        Category::factory()->inactive()->create(['name' => 'Pusta wycofana', 'slug' => 'pusta']); // inactive, no reports → hidden

        $this->report($this->roads, ReportStatus::Submitted, '2026-12-01 23:00:00');
        // Resolved after exactly 2 days.
        $this->report($this->roads, ReportStatus::Resolved, '2026-12-02 00:00:00', '2026-12-04 00:00:00');
        // Rejected reports are never counted.
        $this->report($this->roads, ReportStatus::Rejected, '2026-12-03 10:00:00');
        // Resolved after exactly 12 hours (0.5 day).
        $this->report($this->lighting, ReportStatus::Resolved, '2026-12-05 12:00:00', '2026-12-06 00:00:00');
        $this->report($this->lighting, ReportStatus::InProgress, '2026-12-10 08:00:00');
        $this->report($this->retired, ReportStatus::Accepted, '2026-11-20 09:00:00');
    }

    private function report(Category $category, ReportStatus $status, string $createdAt, ?string $resolvedAt = null): Report
    {
        return Report::factory()->withStatus($status)->create([
            'category_id' => $category->id,
            'created_at' => Carbon::parse($createdAt, 'UTC'),
            'resolved_at' => $resolvedAt === null ? null : Carbon::parse($resolvedAt, 'UTC'),
        ]);
    }

    /**
     * @return array{id: int, name: string, slug: string, icon: string|null, count: int}
     */
    private function row(Category $category, int $count): array
    {
        return ['id' => $category->id, 'name' => $category->name, 'slug' => $category->slug, 'icon' => $category->icon, 'count' => $count];
    }

    public function test_statistics_for_all_reports(): void
    {
        $this->getJson('/api/v1/stats')
            ->assertOk()
            ->assertExactJson(['data' => [
                'period' => ['from' => null, 'to' => null],
                'total' => 5,
                'resolved' => 2,
                // (2 days + 0.5 day) / 2 = 1.25 → one decimal
                'average_resolution_days' => 1.3,
                'categories' => [
                    $this->row($this->roads, 2),
                    $this->row($this->lighting, 2),
                    $this->row($this->retired, 1),
                    $this->row($this->benches, 0),
                ],
            ]]);
    }

    public function test_statistics_for_a_period(): void
    {
        $this->getJson('/api/v1/stats?from=2026-12-01&to=2026-12-05')
            ->assertOk()
            ->assertExactJson(['data' => [
                'period' => ['from' => '2026-12-01', 'to' => '2026-12-05'],
                'total' => 3,
                'resolved' => 2,
                'average_resolution_days' => 1.3,
                'categories' => [
                    $this->row($this->roads, 2),
                    $this->row($this->lighting, 1),
                    $this->row($this->benches, 0),
                    // The retired category has no report in the period, so it is left out.
                ],
            ]]);
    }

    public function test_period_days_are_inclusive_in_utc(): void
    {
        // Only the report created at 2026-12-01 23:00 UTC.
        $this->getJson('/api/v1/stats?from=2026-12-01&to=2026-12-01')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.resolved', 0);
    }

    public function test_open_ended_periods(): void
    {
        $this->getJson('/api/v1/stats?from=2026-12-06')
            ->assertOk()
            ->assertJsonPath('data.period', ['from' => '2026-12-06', 'to' => null])
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.resolved', 0)
            ->assertJsonPath('data.average_resolution_days', null);

        $this->getJson('/api/v1/stats?to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('data.period', ['from' => null, 'to' => '2026-11-30'])
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.categories.0', $this->row($this->retired, 1));
    }

    public function test_empty_period_returns_zeros(): void
    {
        $this->getJson('/api/v1/stats?from=2027-01-01&to=2027-01-31')
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.resolved', 0)
            ->assertJsonPath('data.average_resolution_days', null)
            ->assertJsonPath('data.categories.*.count', [0, 0, 0]);
    }

    public function test_results_are_cached_for_10_minutes_per_period(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->getJson('/api/v1/stats')->assertJsonPath('data.total', 5);

        $this->report($this->roads, ReportStatus::Submitted, '2026-12-10 11:00:00');

        // Same period: served from the cache.
        $this->travel(9)->minutes();
        $this->getJson('/api/v1/stats')->assertJsonPath('data.total', 5);
        // Another period has its own cache entry.
        $this->getJson('/api/v1/stats?from=2026-12-10')->assertJsonPath('data.total', 2);
        // After 10 minutes the numbers are recomputed.
        $this->travel(2)->minutes();
        $this->getJson('/api/v1/stats')->assertJsonPath('data.total', 6);

        Carbon::setTestNow();
    }

    public function test_signed_in_users_get_the_same_statistics(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/stats')
            ->assertOk()
            ->assertJsonPath('data.total', 5);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function invalidPeriods(): array
    {
        return [
            'from not a date' => ['from=yesterday', ['from']],
            'from in wrong format' => ['from=01-12-2026', ['from']],
            'to in wrong format' => ['to=2026/12/31', ['to']],
            'to before from' => ['from=2026-12-10&to=2026-12-01', ['to']],
            'impossible day' => ['from=2026-02-30', ['from']],
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidPeriods')]
    public function test_invalid_period_is_rejected(string $query, array $errors): void
    {
        $this->getJson("/api/v1/stats?{$query}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/stats.get');

        $this->assertNotNull($operation, 'GET /v1/stats is missing from the OpenAPI document');
        foreach (['200', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses'], "Response {$status} is not documented");
        }
        $this->assertEqualsCanonicalizing(['from', 'to'], array_column($operation['parameters'], 'name'));
        $this->assertSame([], $operation['security'] ?? null, 'The endpoint must be documented as public');
        $this->assertSame(
            ['period', 'total', 'resolved', 'average_resolution_days', 'categories'],
            $docs->json('components.schemas.StatsResource.required'),
        );
    }
}
