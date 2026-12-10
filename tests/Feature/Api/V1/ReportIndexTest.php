<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportIndexTest extends TestCase
{
    use RefreshDatabase;

    /** Legnica bbox in the API order minLng,minLat,maxLng,maxLat. */
    private const LEGNICA = '16.05,51.15,16.28,51.26';

    public function test_guest_gets_light_markers_inside_the_bbox(): void
    {
        $category = Category::factory()->create(['slug' => 'road-damage', 'icon' => 'construction']);
        $author = User::factory()->create(['name' => 'Anna Tajna', 'email' => 'anna.tajna@example.com']);
        $report = Report::factory()->for($category)->for($author, 'author')->at(51.2101234, 16.1612345)
            ->create(['description' => 'Private description']);

        $response = $this->getJson('/api/v1/reports?bbox='.self::LEGNICA)
            ->assertOk()
            ->assertExactJson([
                'data' => [[
                    'id' => $report->id,
                    'lat' => 51.2101234,
                    'lng' => 16.1612345,
                    'category' => ['id' => $category->id, 'slug' => 'road-damage', 'icon' => 'construction'],
                    'status' => 'submitted',
                    'upvotes_count' => 0,
                ]],
            ]);

        $this->assertStringNotContainsString('anna.tajna@example.com', $response->getContent());
        $this->assertStringNotContainsString('Private description', $response->getContent());
    }

    public function test_bbox_filter_returns_only_reports_inside(): void
    {
        $inside = Report::factory()->at(51.2100, 16.1600)->create();
        Report::factory()->at(51.2500, 16.1600)->create(); // north of the box
        Report::factory()->at(51.2100, 16.2500)->create(); // east of the box; would match with swapped axes

        $this->getJson('/api/v1/reports?bbox=16.15,51.20,16.17,51.22')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $inside->id);
    }

    public function test_default_excludes_rejected_and_resolved(): void
    {
        foreach (ReportStatus::cases() as $status) {
            Report::factory()->withStatus($status)->create();
        }

        $statuses = collect($this->getJson('/api/v1/reports?bbox='.self::LEGNICA)->assertOk()->json('data'))
            ->pluck('status')->sort()->values()->all();

        $this->assertSame(['accepted', 'assigned', 'in_progress', 'submitted'], $statuses);
    }

    public function test_resolved_is_returned_only_when_requested(): void
    {
        $resolved = Report::factory()->withStatus(ReportStatus::Resolved)->create();
        Report::factory()->withStatus(ReportStatus::Submitted)->create();

        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&status[]=resolved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $resolved->id);

        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&status[]=resolved&status[]=submitted')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_status_filter_limits_to_requested_statuses(): void
    {
        $accepted = Report::factory()->withStatus(ReportStatus::Accepted)->create();
        Report::factory()->withStatus(ReportStatus::Submitted)->create();
        Report::factory()->withStatus(ReportStatus::InProgress)->create();

        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&status[]=accepted')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $accepted->id);
    }

    public function test_rejected_reports_are_never_returned(): void
    {
        Report::factory()->withStatus(ReportStatus::Rejected)->count(2)->create();

        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA)->assertOk()->assertExactJson(['data' => []]);

        $allPublic = collect(['submitted', 'accepted', 'assigned', 'in_progress', 'resolved'])
            ->map(fn (string $s): string => 'status[]='.$s)->implode('&');
        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&'.$allPublic)->assertOk()->assertExactJson(['data' => []]);

        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&status[]=rejected')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status.0']);
    }

    public function test_category_filter(): void
    {
        $lighting = Category::factory()->create();
        $roads = Category::factory()->create();
        $waste = Category::factory()->create();
        $a = Report::factory()->for($lighting)->create();
        $b = Report::factory()->for($roads)->create();
        Report::factory()->for($waste)->create();

        $ids = collect($this->getJson('/api/v1/reports?bbox='.self::LEGNICA."&category[]={$lighting->id}&category[]={$roads->id}")
            ->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$a->id, $b->id], $ids);
    }

    public function test_date_range_filter_is_inclusive(): void
    {
        $before = Report::factory()->create(['created_at' => Carbon::parse('2026-11-30 23:59:59', 'UTC')]);
        $first = Report::factory()->create(['created_at' => Carbon::parse('2026-12-01 00:00:00', 'UTC')]);
        $last = Report::factory()->create(['created_at' => Carbon::parse('2026-12-03 23:59:59', 'UTC')]);
        $after = Report::factory()->create(['created_at' => Carbon::parse('2026-12-04 00:00:00', 'UTC')]);

        $ids = collect($this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&from=2026-12-01&to=2026-12-03')
            ->assertOk()->json('data'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$first->id, $last->id], $ids);
        $this->assertNotContains($before->id, $ids);
        $this->assertNotContains($after->id, $ids);

        $this->assertCount(3, $this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&from=2026-12-01')->json('data'));
        $this->assertCount(3, $this->getJson('/api/v1/reports?bbox='.self::LEGNICA.'&to=2026-12-03')->json('data'));
    }

    public function test_results_are_newest_first_and_capped(): void
    {
        config(['menel.map_marker_limit' => 3]);

        $reports = collect(range(1, 4))->map(fn (int $day) => Report::factory()->create([
            'created_at' => Carbon::parse("2026-12-0{$day} 12:00:00", 'UTC'),
        ]));

        $ids = collect($this->getJson('/api/v1/reports?bbox='.self::LEGNICA)->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$reports[3]->id, $reports[2]->id, $reports[1]->id], $ids);
    }

    public function test_default_limit_is_500(): void
    {
        $this->assertSame(500, config('menel.map_marker_limit'));
    }

    public function test_query_count_does_not_grow_with_results(): void
    {
        Report::factory()->count(2)->create();
        DB::enableQueryLog();
        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA)->assertOk();
        $fewQueries = count(DB::getQueryLog());

        Report::factory()->count(8)->create();
        DB::flushQueryLog();
        $this->getJson('/api/v1/reports?bbox='.self::LEGNICA)->assertOk()->assertJsonCount(10, 'data');

        $this->assertSame($fewQueries, count(DB::getQueryLog()));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'missing bbox' => ['', 'bbox'],
            'bbox with 3 values' => ['bbox=16.05,51.15,16.28', 'bbox'],
            'bbox not numeric' => ['bbox=a,b,c,d', 'bbox'],
            'bbox min > max' => ['bbox=16.28,51.26,16.05,51.15', 'bbox'],
            'bbox latitude out of range' => ['bbox=16.05,-95,16.28,51.26', 'bbox'],
            'bbox longitude out of range' => ['bbox=-181,51.15,16.28,51.26', 'bbox'],
            'bbox as array' => ['bbox[]=1', 'bbox'],
            'unknown category' => ['bbox='.self::LEGNICA.'&category[]=999999', 'category.0'],
            'category not integer' => ['bbox='.self::LEGNICA.'&category[]=abc', 'category.0'],
            'category not array' => ['bbox='.self::LEGNICA.'&category=1', 'category'],
            'unknown status' => ['bbox='.self::LEGNICA.'&status[]=closed', 'status.0'],
            'status not array' => ['bbox='.self::LEGNICA.'&status=submitted', 'status'],
            'invalid from date' => ['bbox='.self::LEGNICA.'&from=01-12-2026', 'from'],
            'invalid to date' => ['bbox='.self::LEGNICA.'&to=2026-13-01', 'to'],
            'to before from' => ['bbox='.self::LEGNICA.'&from=2026-12-05&to=2026-12-01', 'to'],
        ];
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_input_returns_422(string $query, string $field): void
    {
        $this->getJson('/api/v1/reports?'.$query)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    public function test_endpoint_is_documented_in_openapi(): void
    {
        $this->app['env'] = 'local';

        $operation = $this->getJson('/docs/api.json')->assertOk()->json('paths./v1/reports.get');

        $this->assertNotNull($operation, 'GET /v1/reports is missing from the OpenAPI document');
        $this->assertSame([], $operation['security']);

        $parameters = collect($operation['parameters'])->pluck('name')->all();
        foreach (['bbox', 'category[]', 'status[]', 'from', 'to'] as $name) {
            $this->assertContains($name, $parameters);
        }
        $this->assertArrayHasKey('200', $operation['responses']);
        $this->assertArrayHasKey('422', $operation['responses']);
    }
}
