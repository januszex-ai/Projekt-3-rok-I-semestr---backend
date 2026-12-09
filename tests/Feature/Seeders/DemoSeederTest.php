<?php

namespace Tests\Feature\Seeders;

use App\Enums\AuditAction;
use App\Enums\PhotoType;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Events\ReportAssigned;
use App\Events\ReportStatusChanged;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\ReportPhoto;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        config(['menel.seed_demo.password' => null, 'menel.seed_admin' => ['email' => 'admin@menel.local', 'password' => null]]);
    }

    private function seedDemo(): void
    {
        $this->seed(DemoSeeder::class);
    }

    public function test_creates_one_admin_two_officers_and_three_residents_who_can_log_in(): void
    {
        config(['menel.seed_demo.password' => 'Demo-pass-1', 'menel.seed_admin.password' => 'Admin-pass-1']);
        $this->seedDemo();

        $accounts = [['admin@menel.local', UserRole::Admin, 'Admin-pass-1']];
        foreach (DemoSeeder::OFFICERS as $officer) {
            $accounts[] = [$officer['email'], UserRole::Officer, 'Demo-pass-1'];
        }
        foreach (DemoSeeder::RESIDENTS as $resident) {
            $accounts[] = [$resident['email'], UserRole::Resident, 'Demo-pass-1'];
        }

        config(['sanctum.stateful' => ['spa.menel.test']]);
        foreach ($accounts as [$email, $role, $password]) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame($role, $user->role, $email);
            $this->assertTrue($user->is_active, $email);

            $this->withHeaders(['Origin' => 'http://spa.menel.test', 'Referer' => 'http://spa.menel.test/'])
                ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])
                ->assertOk()
                ->assertJsonPath('data.role', $role->value);
            $this->app['auth']->forgetGuards();
        }

        $this->assertSame(1, User::query()->where('role', UserRole::Admin)->count());
        $this->assertSame(2, User::query()->where('role', UserRole::Officer)->count());
        $this->assertSame(3, User::query()->where('role', UserRole::Resident)->count());
    }

    public function test_seeds_forty_reports_in_legnica_in_every_status(): void
    {
        $this->seedDemo();

        $reports = Report::query()->get();
        $bbox = config('menel.bbox');

        $this->assertCount(40, $reports);
        $this->assertEqualsCanonicalizing(
            array_map(fn (ReportStatus $status): string => $status->value, ReportStatus::cases()),
            $reports->pluck('status')->map->value->unique()->values()->all(),
        );
        $this->assertSame(4, $reports->where('status', ReportStatus::Rejected)->count());
        $this->assertSame(10, $reports->where('status', ReportStatus::Resolved)->count());

        $residentIds = User::query()->where('role', UserRole::Resident)->pluck('id');
        foreach ($reports as $report) {
            $this->assertContains($report->author_id, $residentIds);
            $this->assertGreaterThanOrEqual($bbox['min_lat'], $report->lat);
            $this->assertLessThanOrEqual($bbox['max_lat'], $report->lat);
            $this->assertGreaterThanOrEqual($bbox['min_lng'], $report->lng);
            $this->assertLessThanOrEqual($bbox['max_lng'], $report->lng);
        }
    }

    public function test_report_fields_match_their_status(): void
    {
        $this->seedDemo();
        $officerIds = User::query()->where('role', UserRole::Officer)->pluck('id');

        foreach (Report::query()->get() as $report) {
            $assigned = in_array($report->status, [ReportStatus::Assigned, ReportStatus::InProgress, ReportStatus::Resolved], true);
            $assigned
                ? $this->assertContains($report->assigned_to_id, $officerIds)
                : $this->assertNull($report->assigned_to_id);
            $report->status === ReportStatus::Rejected
                ? $this->assertNotEmpty($report->rejection_reason)
                : $this->assertNull($report->rejection_reason);
            $report->status === ReportStatus::Resolved
                ? $this->assertNotNull($report->resolved_at)
                : $this->assertNull($report->resolved_at);
        }
    }

    public function test_status_history_follows_the_lifecycle_in_chronological_order(): void
    {
        $this->seedDemo();
        $now = Carbon::now();

        foreach (Report::query()->with('statusChanges')->get() as $report) {
            $history = $report->statusChanges;

            $this->assertNull($history->first()?->old_status, "Report {$report->id}: first entry must be the submission");
            $this->assertSame(ReportStatus::Submitted, $history->first()?->new_status);
            $this->assertSame($report->status, $history->last()?->new_status);
            $this->assertTrue($report->created_at->equalTo($history->first()->created_at));

            foreach ($history->skip(1)->values() as $i => $change) {
                $previous = $history[$i];
                $this->assertSame($previous->new_status, $change->old_status);
                $this->assertTrue($change->old_status?->canTransitionTo($change->new_status), "Report {$report->id}: {$change->old_status?->value} → {$change->new_status->value}");
                $this->assertTrue($change->created_at->greaterThan($previous->created_at));
            }

            $this->assertTrue($history->last()->created_at->lessThan($now), 'History must not be in the future');
            $this->assertTrue($report->created_at->greaterThan($now->copy()->subDays(80)));
        }

        // Every status change and assignment is in the audit log, like through the API.
        $this->assertSame(
            DB::table('report_status_changes')->whereNotNull('old_status')->count(),
            AuditLog::query()->where('action', AuditAction::ReportStatusChanged)->count(),
        );
        $this->assertSame(
            Report::query()->whereNotNull('assigned_to_id')->count(),
            AuditLog::query()->where('action', AuditAction::ReportAssigned)->count(),
        );
    }

    public function test_reports_have_photos_comments_and_upvotes(): void
    {
        $this->seedDemo();

        $reportPhotos = ReportPhoto::query()->where('type', PhotoType::Report)->get();
        $this->assertGreaterThanOrEqual(30, $reportPhotos->count());
        foreach (ReportPhoto::query()->get() as $photo) {
            Storage::disk('public')->assertExists($photo->path);
            $this->assertSame('image/jpeg', Storage::disk('public')->mimeType($photo->path));
        }

        // Exactly one after-fix photo per resolved report, none elsewhere.
        $resolvedIds = Report::query()->where('status', ReportStatus::Resolved)->pluck('id')->sort()->values();
        $this->assertEquals($resolvedIds, ReportPhoto::query()->where('type', PhotoType::AfterFix)->pluck('report_id')->sort()->values());

        $this->assertGreaterThanOrEqual(20, ReportComment::query()->count());
        $staffIds = User::query()->whereIn('role', [UserRole::Officer, UserRole::Admin])->pluck('id');
        $this->assertSame(0, ReportComment::query()->whereNotIn('author_id', $staffIds)->count());

        $upvotes = DB::table('report_upvotes')->get();
        $this->assertGreaterThanOrEqual(20, $upvotes->count());
        $reports = Report::query()->with('statusChanges')->get()->keyBy('id');
        foreach ($upvotes as $upvote) {
            $report = $reports[$upvote->report_id];
            $this->assertNotSame($report->author_id, $upvote->user_id, 'Authors do not upvote their own reports');
            // Upvoted while the report was still open (before its second history entry).
            $next = $report->statusChanges->get(1);
            if ($next !== null) {
                $this->assertTrue(Carbon::parse($upvote->created_at)->lessThan($next->created_at));
            }
        }
    }

    public function test_map_and_staff_panel_are_filled(): void
    {
        $this->seedDemo();
        $bbox = config('menel.bbox');
        $officer = User::query()->where('email', DemoSeeder::OFFICERS[0]['email'])->firstOrFail();

        $this->getJson('/api/v1/reports?bbox='.implode(',', [$bbox['min_lng'], $bbox['min_lat'], $bbox['max_lng'], $bbox['max_lat']]))
            ->assertOk()
            ->assertJsonCount(26, 'data'); // open reports; resolved/rejected are hidden by default

        $this->actingAs($officer)->getJson('/api/v1/staff/reports')
            ->assertOk()
            ->assertJsonPath('meta.total', 40);
    }

    public function test_no_domain_events_reach_listeners_while_seeding(): void
    {
        $heard = 0;
        Event::listen([ReportStatusChanged::class, ReportAssigned::class], function () use (&$heard): void {
            $heard++;
        });

        $this->seedDemo();

        $this->assertSame(0, $heard);
    }

    public function test_is_deterministic_and_idempotent(): void
    {
        $this->seedDemo();
        $first = Report::query()->orderBy('id')->get(['description', 'status'])->toArray();
        $existing = User::query()->where('email', DemoSeeder::RESIDENTS[0]['email'])->firstOrFail();
        $existing->forceFill(['password' => 'kept-password'])->save();

        $this->seedDemo();

        $this->assertSame(40, Report::query()->count());
        $this->assertSame(6, User::query()->count());
        $this->assertTrue(Hash::check('kept-password', (string) $existing->fresh()?->password));
        $this->assertSame($first, Report::query()->orderBy('id')->get(['description', 'status'])->toArray());
    }

    public function test_is_skipped_outside_local_without_a_password(): void
    {
        $this->app['env'] = 'production';

        // db:seed asks for confirmation in production; --force answers it like a deploy script would.
        $this->artisan('db:seed', ['--class' => DemoSeeder::class, '--force' => true])
            ->expectsOutputToContain('DemoSeeder skipped')
            ->assertSuccessful();

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Report::query()->count());
    }
}
