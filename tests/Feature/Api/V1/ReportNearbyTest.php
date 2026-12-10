<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportNearbyTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = 51.2100000;

    private const LNG = 16.1600000;

    /** Sphere radius used by MySQL's ST_Distance_Sphere. */
    private const EARTH_RADIUS_M = 6370986;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::factory()->create();
    }

    /**
     * A report $north / $east metres away from the search point (negative = south / west).
     */
    private function reportAt(float $north, float $east = 0, ?Category $category = null, ReportStatus $status = ReportStatus::Submitted): Report
    {
        $lat = self::LAT + rad2deg($north / self::EARTH_RADIUS_M);
        $lng = self::LNG + rad2deg($east / (self::EARTH_RADIUS_M * cos(deg2rad(self::LAT))));

        return Report::factory()
            ->for($category ?? $this->category)
            ->at(round($lat, 7), round($lng, 7))
            ->withStatus($status)
            ->create();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return TestResponse<JsonResponse>
     */
    private function nearby(array $query = []): TestResponse
    {
        return $this->getJson('/api/v1/reports/nearby?'.http_build_query(array_merge([
            'lat' => self::LAT,
            'lng' => self::LNG,
            'category_id' => $this->category->id,
        ], $query)));
    }

    /**
     * @return list<int>
     */
    private function ids(TestResponse $response): array
    {
        return array_column($response->assertOk()->json('data'), 'id');
    }

    public function test_only_reports_within_the_default_100_m_radius_are_returned(): void
    {
        $author = User::factory()->create(['email' => 'author@example.com']);
        $near = $this->reportAt(50);
        $near->author()->associate($author)->forceFill(['created_at' => Carbon::parse('2026-12-01 10:15:00', 'UTC')])->save();
        $this->reportAt(150);

        $response = $this->nearby()->assertOk()->assertExactJson(['data' => [[
            'id' => $near->id,
            'category' => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
                'icon' => $this->category->icon,
            ],
            'status' => 'submitted',
            'description' => $near->description,
            'lat' => $near->lat,
            'lng' => $near->lng,
            'distance_m' => 50,
            'created_at' => '2026-12-01T10:15:00+00:00',
        ]]]);

        $this->assertStringNotContainsString('author@example.com', $response->getContent());
        $response->assertJsonMissingPath('data.0.author_id');
    }

    public function test_reports_of_another_category_are_not_returned(): void
    {
        $same = $this->reportAt(30);
        $this->reportAt(10, category: Category::factory()->create());

        $this->assertSame([$same->id], $this->ids($this->nearby()));
    }

    public function test_only_open_reports_are_returned(): void
    {
        $open = array_map(
            fn (ReportStatus $status): int => $this->reportAt(10 * (count(ReportStatus::open()) + 1), status: $status)->id,
            ReportStatus::open(),
        );
        $this->reportAt(5, status: ReportStatus::Resolved);
        $this->reportAt(5, status: ReportStatus::Rejected);

        $this->assertEqualsCanonicalizing($open, $this->ids($this->nearby()));
    }

    public function test_at_most_five_reports_are_returned_nearest_first(): void
    {
        $byDistance = [];
        foreach ([70, 10, 60, 30, 20, 50, 40] as $metres) {
            $byDistance[$metres] = $this->reportAt(-$metres, $metres / 2)->id; // south-east, mixed creation order
        }
        ksort($byDistance);

        $response = $this->nearby();

        $this->assertSame(array_slice(array_values($byDistance), 0, 5), $this->ids($response));
        $distances = array_column($response->json('data'), 'distance_m');
        $this->assertSame([11, 22, 34, 45, 56], $distances); // metres south * sqrt(1.25), rounded
    }

    public function test_radius_can_be_widened_up_to_500_m(): void
    {
        $at150 = $this->reportAt(150);
        $at490 = $this->reportAt(0, 490);
        $this->reportAt(0, 510);

        $this->assertSame([$at150->id], $this->ids($this->nearby(['radius' => 200])));
        $this->assertSame([$at150->id, $at490->id], $this->ids($this->nearby(['radius' => 500])));
    }

    /**
     * The bounding-box pre-filter must not cut off reports close to the circle edge in any direction.
     */
    public function test_reports_near_the_circle_edge_are_found_in_every_direction(): void
    {
        $inside = [
            $this->reportAt(98, 0),
            $this->reportAt(-98, 0),
            $this->reportAt(0, 98),
            $this->reportAt(0, -98),
            $this->reportAt(69, 69), // ~97.6 m north-east
        ];
        $this->reportAt(102, 0);
        $this->reportAt(0, -102);
        $this->reportAt(72, 72); // ~101.8 m

        $this->assertEqualsCanonicalizing(
            array_map(fn (Report $report): int => $report->id, $inside),
            $this->ids($this->nearby()),
        );
    }

    public function test_empty_list_when_nothing_is_nearby(): void
    {
        $this->nearby()->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_signed_in_users_can_use_it_too(): void
    {
        $near = $this->reportAt(20);

        $this->actingAs(User::factory()->create(), 'web');

        $this->assertSame([$near->id], $this->ids($this->nearby()));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'missing lat' => [['lat' => null], 'lat'],
            'missing lng' => [['lng' => null], 'lng'],
            'non-numeric lat' => [['lat' => 'north'], 'lat'],
            'point outside Legnica' => [['lat' => 51.1079, 'lng' => 17.0385], 'lat'],
            'swapped coordinates' => [['lat' => self::LNG, 'lng' => self::LAT], 'lat'],
            'missing category' => [['category_id' => null], 'category_id'],
            'unknown category' => [['category_id' => 999999], 'category_id'],
            'radius above 500' => [['radius' => 501], 'radius'],
            'radius zero' => [['radius' => 0], 'radius'],
            'radius not an integer' => [['radius' => '100.5'], 'radius'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidQueries')]
    public function test_invalid_query_is_rejected(array $query, string $field): void
    {
        $this->nearby($query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/reports/nearby.get');

        $this->assertNotNull($operation, 'GET /v1/reports/nearby is missing from the OpenAPI document');
        $this->assertSame([], $operation['security']);
        $parameters = collect($operation['parameters'])->keyBy('name');
        $this->assertEqualsCanonicalizing(['lat', 'lng', 'category_id', 'radius'], $parameters->keys()->all());
        $this->assertTrue($parameters['lat']['required']);
        $this->assertTrue($parameters['category_id']['required']);
        $this->assertFalse($parameters['radius']['required'] ?? false);
        $this->assertSame(500, $parameters['radius']['schema']['maximum']);
        $this->assertSame(100, $parameters['radius']['schema']['default']);
        foreach (['200', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses']);
        }
        $this->assertSame('integer', $docs->json('components.schemas.NearbyReportResource.properties.distance_m.type'));
        $this->assertContains('distance_m', $docs->json('components.schemas.NearbyReportResource.required'));
    }
}
