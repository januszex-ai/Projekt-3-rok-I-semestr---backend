<?php

namespace Tests\Feature\Seeders;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\DemoReportSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_the_six_active_categories(): void
    {
        $this->seed();

        $this->assertEqualsCanonicalizing(
            ['street-lighting', 'road-damage', 'signs', 'street-furniture', 'illegal-waste', 'other'],
            Category::query()->pluck('slug')->all(),
        );
        $this->assertSame(6, Category::query()->where('is_active', true)->count());
        $this->assertDatabaseHas('categories', ['slug' => 'street-lighting', 'name' => 'Oświetlenie uliczne', 'icon' => 'lightbulb']);
    }

    public function test_seeds_twenty_public_reports_inside_legnica_by_the_demo_resident(): void
    {
        $this->seed();

        $resident = User::query()->where('email', DemoReportSeeder::RESIDENT_EMAIL)->firstOrFail();
        $reports = Report::query()->with('category')->get();
        $bbox = config('menel.bbox');

        $this->assertCount(20, $reports);

        foreach ($reports as $report) {
            $this->assertSame($resident->id, $report->author_id);
            $this->assertNotSame(ReportStatus::Rejected, $report->status);
            $this->assertGreaterThanOrEqual($bbox['min_lat'], $report->lat);
            $this->assertLessThanOrEqual($bbox['max_lat'], $report->lat);
            $this->assertGreaterThanOrEqual($bbox['min_lng'], $report->lng);
            $this->assertLessThanOrEqual($bbox['max_lng'], $report->lng);
            $this->assertNotEmpty($report->description);
        }

        // Most reports are open, so the default map (without resolved) is filled.
        $this->assertGreaterThanOrEqual(15, $reports->where('status', '!=', ReportStatus::Resolved)->count());
    }

    public function test_all_seeded_reports_are_found_by_the_legnica_bbox_scope(): void
    {
        $this->seed();
        $bbox = config('menel.bbox');

        $count = Report::query()
            ->withinBbox($bbox['min_lat'], $bbox['min_lng'], $bbox['max_lat'], $bbox['max_lng'])
            ->count();

        $this->assertSame(20, $count);
    }

    public function test_seeding_again_does_not_duplicate_data(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(6, Category::query()->count());
        $this->assertSame(20, Report::query()->count());
        $this->assertSame(1, User::query()->where('email', DemoReportSeeder::RESIDENT_EMAIL)->count());
    }

    public function test_demo_report_seeder_runs_on_its_own(): void
    {
        $this->seed(DemoReportSeeder::class);

        $this->assertSame(count(CategorySeeder::CATEGORIES), Category::query()->count());
        $this->assertSame(20, Report::query()->count());
    }
}
