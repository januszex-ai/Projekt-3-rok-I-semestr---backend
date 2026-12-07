<?php

namespace Tests\Feature\Models;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\ReportStatusChange;
use App\Models\User;
use App\ValueObjects\Point;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_created_report_round_trips_the_same_lat_lng(): void
    {
        $report = Report::factory()->at(51.2101234, 16.1612345)->create();

        $fresh = Report::query()->findOrFail($report->id);

        $this->assertInstanceOf(Point::class, $fresh->location);
        $this->assertSame(51.2101234, $fresh->lat);
        $this->assertSame(16.1612345, $fresh->lng);
    }

    public function test_location_is_stored_with_correct_axis_order_and_srid(): void
    {
        $report = Report::factory()->at(51.2101234, 16.1612345)->create();

        $row = DB::selectOne(
            'SELECT ST_Latitude(location) AS lat, ST_Longitude(location) AS lng, ST_SRID(location) AS srid FROM reports WHERE id = ?',
            [$report->id],
        );

        $this->assertEqualsWithDelta(51.2101234, (float) $row->lat, 1e-9);
        $this->assertEqualsWithDelta(16.1612345, (float) $row->lng, 1e-9);
        $this->assertSame(4326, (int) $row->srid);
    }

    public function test_factory_places_reports_inside_the_legnica_bbox(): void
    {
        $bbox = config('menel.bbox');

        foreach (Report::factory()->count(20)->create() as $report) {
            $this->assertGreaterThanOrEqual($bbox['min_lat'], $report->lat);
            $this->assertLessThanOrEqual($bbox['max_lat'], $report->lat);
            $this->assertGreaterThanOrEqual($bbox['min_lng'], $report->lng);
            $this->assertLessThanOrEqual($bbox['max_lng'], $report->lng);
        }
    }

    public function test_within_bbox_scope_returns_only_reports_inside(): void
    {
        $inside = Report::factory()->at(51.2100, 16.1600)->create();
        Report::factory()->at(51.2500, 16.1600)->create(); // north of the box
        Report::factory()->at(51.2100, 16.2500)->create(); // east of the box (would match if lat/lng were swapped)

        $ids = Report::query()->withinBbox(51.20, 16.15, 51.22, 16.17)->pluck('id')->all();

        $this->assertSame([$inside->id], $ids);
    }

    public function test_nearby_scope_filters_by_distance_in_metres(): void
    {
        $center = new Point(51.2100000, 16.1600000);
        $close = Report::factory()->at(51.2104000, 16.1600000)->create(); // ~44 m north
        Report::factory()->at(51.2200000, 16.1600000)->create(); // ~1.1 km north

        $ids = Report::query()->nearby($center, 100)->pluck('id')->all();

        $this->assertSame([$close->id], $ids);
    }

    public function test_with_distance_from_scope_adds_the_distance_in_metres(): void
    {
        $center = new Point(51.2100000, 16.1600000);
        $report = Report::factory()->at(51.2104000, 16.1600000)->create(); // 0.0004° north

        $found = Report::query()->withDistanceFrom($center)->findOrFail($report->id);

        // 0.0004° of latitude on MySQL's sphere (R = 6 370 986 m).
        $this->assertEqualsWithDelta(deg2rad(0.0004) * 6370986, $found->distance_m, 0.01);
        $this->assertEqualsWithDelta(51.2104, $found->lat, 1e-7); // all report columns are still selected
    }

    public function test_relations_and_defaults(): void
    {
        $author = User::factory()->create();
        $officer = User::factory()->create();
        $category = Category::factory()->create();

        $report = Report::factory()->for($author, 'author')->for($category)->assignedTo($officer)->create();
        $change = ReportStatusChange::factory()->for($report)->create([
            'old_status' => ReportStatus::Accepted,
            'new_status' => ReportStatus::Assigned,
            'actor_id' => $officer->id,
        ]);

        $this->assertTrue($report->author->is($author));
        $this->assertTrue($report->category->is($category));
        $this->assertTrue($report->assignee->is($officer));
        $this->assertSame(ReportStatus::Assigned, $report->status);
        $this->assertTrue($report->statusChanges->first()->is($change));
        $this->assertSame(ReportStatus::Assigned, $change->new_status);
        $this->assertTrue($change->actor->is($officer));
        $this->assertNull($change->updated_at ?? null);
        $this->assertTrue($author->reports->first()->is($report));
        $this->assertTrue($officer->assignedReports->first()->is($report));
        $this->assertSame(1, $category->reports()->count());
    }

    public function test_new_report_defaults_to_submitted(): void
    {
        $report = new Report;

        $this->assertSame(ReportStatus::Submitted, $report->status);
    }

    public function test_schema_has_spatial_index_and_not_null_point(): void
    {
        $this->assertTrue(Schema::hasTable('categories'));
        $this->assertTrue(Schema::hasTable('report_status_changes'));
        $this->assertFalse(Schema::hasColumn('report_status_changes', 'updated_at'));

        $column = DB::selectOne(
            "SELECT DATA_TYPE AS type, IS_NULLABLE AS nullable, SRS_ID AS srid FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reports' AND COLUMN_NAME = 'location'",
        );
        $this->assertSame('point', $column->type);
        $this->assertSame('NO', $column->nullable);
        $this->assertSame(4326, (int) $column->srid);

        $index = DB::selectOne("SHOW INDEX FROM reports WHERE Column_name = 'location'");
        $this->assertSame('SPATIAL', $index->Index_type);
    }

    public function test_deleting_a_report_removes_its_status_history(): void
    {
        $change = ReportStatusChange::factory()->create();

        $change->report->delete();

        $this->assertDatabaseMissing('report_status_changes', ['id' => $change->id]);
    }
}
