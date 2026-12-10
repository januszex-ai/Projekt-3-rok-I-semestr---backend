<?php

namespace Tests\Feature\Api\V1\Staff;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffReportIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->officer = User::factory()->officer()->create();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return TestResponse<JsonResponse>
     */
    private function list(array $query = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->officer, 'web')
            ->getJson('/api/v1/staff/reports'.($query === [] ? '' : '?'.http_build_query($query)));
    }

    /**
     * @return list<int>
     */
    private function ids(TestResponse $response): array
    {
        return array_column($response->assertOk()->json('data'), 'id');
    }

    public function test_officer_sees_reports_with_author_assignee_and_upvotes(): void
    {
        $category = Category::factory()->create(['name' => 'Drogi', 'slug' => 'roads', 'icon' => 'construction']);
        $author = User::factory()->create(['name' => 'Jan Mieszkaniec', 'email' => 'jan@example.com']);
        $assignee = User::factory()->officer()->create(['name' => 'Anna Urzędniczka']);
        $report = Report::factory()->for($category)->for($author, 'author')->assignedTo($assignee)
            ->at(51.2101234, 16.1612345)
            ->create([
                'description' => 'Dziura w jezdni.',
                'created_at' => Carbon::parse('2026-12-01 10:15:00', 'UTC'),
                'updated_at' => Carbon::parse('2026-12-02 08:00:00', 'UTC'),
            ]);
        $report->upvoters()->attach(User::factory()->count(2)->create());

        $response = $this->list()->assertOk();

        $this->assertSame([
            'id' => $report->id,
            'category' => ['id' => $category->id, 'name' => 'Drogi', 'slug' => 'roads', 'icon' => 'construction'],
            'status' => 'assigned',
            'description' => 'Dziura w jezdni.',
            'lat' => 51.2101234,
            'lng' => 16.1612345,
            'author' => ['id' => $author->id, 'name' => 'Jan Mieszkaniec', 'email' => 'jan@example.com'],
            'assignee' => ['id' => $assignee->id, 'name' => 'Anna Urzędniczka'],
            'upvotes_count' => 2,
            'rejection_reason' => null,
            'resolved_at' => null,
            'created_at' => '2026-12-01T10:15:00+00:00',
            'updated_at' => '2026-12-02T08:00:00+00:00',
        ], $response->json('data.0'));
        $response->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'per_page', 'total', 'last_page']]);
    }

    public function test_unassigned_report_has_null_assignee(): void
    {
        Report::factory()->create();

        $this->list()->assertOk()->assertJsonPath('data.0.assignee', null)->assertJsonPath('data.0.upvotes_count', 0);
    }

    public function test_admin_can_list_reports(): void
    {
        $report = Report::factory()->create();

        $this->assertSame([$report->id], $this->ids($this->list(as: User::factory()->admin()->create())));
    }

    public function test_resident_gets_403(): void
    {
        Report::factory()->create();

        $this->list(as: User::factory()->create())->assertForbidden();
    }

    public function test_inactive_officer_gets_403(): void
    {
        $this->list(as: User::factory()->officer()->inactive()->create())
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/v1/staff/reports')->assertUnauthorized();
    }

    public function test_all_statuses_are_listed_by_default(): void
    {
        foreach (ReportStatus::cases() as $status) {
            Report::factory()->withStatus($status)->create();
        }

        $statuses = array_column($this->list()->assertOk()->json('data'), 'status');

        $this->assertEqualsCanonicalizing(array_column(ReportStatus::cases(), 'value'), $statuses);
    }

    public function test_rejected_and_resolved_details_are_included(): void
    {
        $rejected = Report::factory()->withStatus(ReportStatus::Rejected)->create(['rejection_reason' => 'Poza zakresem miasta.']);
        Report::factory()->withStatus(ReportStatus::Resolved)->create(['resolved_at' => Carbon::parse('2026-12-03 12:00:00', 'UTC')]);

        $data = collect($this->list()->assertOk()->json('data'))->keyBy('status');

        $this->assertSame('Poza zakresem miasta.', $data['rejected']['rejection_reason']);
        $this->assertSame($rejected->id, $data['rejected']['id']);
        $this->assertSame('2026-12-03T12:00:00+00:00', $data['resolved']['resolved_at']);
    }

    public function test_status_filter(): void
    {
        $submitted = Report::factory()->create();
        $rejected = Report::factory()->withStatus(ReportStatus::Rejected)->create();
        Report::factory()->withStatus(ReportStatus::Accepted)->create();

        $this->assertEqualsCanonicalizing(
            [$submitted->id, $rejected->id],
            $this->ids($this->list(['status' => ['submitted', 'rejected']])),
        );
    }

    public function test_category_filter(): void
    {
        $roads = Category::factory()->create();
        $inactive = Category::factory()->inactive()->create();
        $road = Report::factory()->for($roads)->create();
        $old = Report::factory()->for($inactive)->create();
        Report::factory()->create();

        $this->assertEqualsCanonicalizing([$road->id, $old->id], $this->ids($this->list(['category' => [$roads->id, $inactive->id]])));
    }

    public function test_date_filter_is_inclusive_and_in_utc(): void
    {
        Report::factory()->create(['created_at' => Carbon::parse('2026-11-30 23:59:59', 'UTC')]);
        $first = Report::factory()->create(['created_at' => Carbon::parse('2026-12-01 00:00:00', 'UTC')]);
        $last = Report::factory()->create(['created_at' => Carbon::parse('2026-12-03 23:59:59', 'UTC')]);
        Report::factory()->create(['created_at' => Carbon::parse('2026-12-04 00:00:00', 'UTC')]);

        $this->assertSame([$last->id, $first->id], $this->ids($this->list(['from' => '2026-12-01', 'to' => '2026-12-03'])));
    }

    public function test_assigned_to_me_filter(): void
    {
        $mine = Report::factory()->assignedTo($this->officer)->create();
        Report::factory()->assignedTo(User::factory()->officer()->create())->create();
        Report::factory()->create();

        $this->assertSame([$mine->id], $this->ids($this->list(['assigned_to' => 'me'])));
    }

    public function test_filters_combine(): void
    {
        $category = Category::factory()->create();
        $match = Report::factory()->for($category)->assignedTo($this->officer)->create();
        Report::factory()->for($category)->create(); // not mine
        Report::factory()->assignedTo($this->officer)->create(); // other category

        $this->assertSame([$match->id], $this->ids($this->list([
            'assigned_to' => 'me',
            'category' => [$category->id],
            'status' => ['assigned'],
        ])));
    }

    public function test_sorting(): void
    {
        $old = Report::factory()->create(['created_at' => Carbon::parse('2026-12-01 10:00:00', 'UTC')]);
        $new = Report::factory()->create(['created_at' => Carbon::parse('2026-12-03 10:00:00', 'UTC')]);
        $middle = Report::factory()->create(['created_at' => Carbon::parse('2026-12-02 10:00:00', 'UTC')]);
        $new->upvoters()->attach(User::factory()->create());
        $old->upvoters()->attach(User::factory()->count(3)->create());

        $this->assertSame([$new->id, $middle->id, $old->id], $this->ids($this->list()));
        $this->assertSame([$new->id, $middle->id, $old->id], $this->ids($this->list(['sort' => '-created_at'])));
        $this->assertSame([$old->id, $middle->id, $new->id], $this->ids($this->list(['sort' => 'created_at'])));
        $this->assertSame([$old->id, $new->id, $middle->id], $this->ids($this->list(['sort' => '-upvotes_count'])));
        $this->assertSame([$middle->id, $new->id, $old->id], $this->ids($this->list(['sort' => 'upvotes_count'])));
    }

    public function test_equal_sort_values_are_ordered_by_newest_id(): void
    {
        $at = Carbon::parse('2026-12-01 10:00:00', 'UTC');
        $first = Report::factory()->create(['created_at' => $at]);
        $second = Report::factory()->create(['created_at' => $at]);

        $this->assertSame([$second->id, $first->id], $this->ids($this->list()));
    }

    public function test_pagination_uses_25_per_page_and_keeps_filters_in_links(): void
    {
        Report::factory()->count(26)->create();

        $page1 = $this->list(['status' => ['submitted']])->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonPath('meta.total', 26)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertStringContainsString('status', urldecode((string) $page1->json('links.next')));

        $this->list(['status' => ['submitted'], 'page' => 2])->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_list_has_no_n_plus_one_queries(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->list()->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        Report::factory()->assignedTo($this->officer)->create();
        $withOne = $count();
        Report::factory()->count(5)->assignedTo(User::factory()->officer()->create())->create();
        Report::factory()->count(5)->create();

        $this->assertSame($withOne, $count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'unknown status' => [['status' => ['closed']], 'status.0'],
            'status not an array' => [['status' => 'submitted'], 'status'],
            'unknown category' => [['category' => [999999]], 'category.0'],
            'bad from date' => [['from' => '01.12.2026'], 'from'],
            'to before from' => [['from' => '2026-12-03', 'to' => '2026-12-01'], 'to'],
            'assigned_to other than me' => [['assigned_to' => '5'], 'assigned_to'],
            'unknown sort' => [['sort' => 'description'], 'sort'],
            'page zero' => [['page' => 0], 'page'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('invalidQueries')]
    public function test_invalid_query_is_rejected(array $query, string $field): void
    {
        $this->list($query)->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/staff/reports.get');

        $this->assertNotNull($operation, 'GET /v1/staff/reports is missing from the OpenAPI document');
        $this->assertArrayNotHasKey('security', $operation, 'requires the session cookie (global security)');
        $names = array_column($operation['parameters'], 'name');
        foreach (['status[]', 'category[]', 'from', 'to', 'assigned_to', 'sort', 'page'] as $name) {
            $this->assertContains($name, $names);
        }
        foreach (['200', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses']);
        }
        $body = $operation['responses']['200']['content']['application/json']['schema'];
        $this->assertEqualsCanonicalizing(['data', 'links', 'meta'], $body['required']);
        $this->assertSame('#/components/schemas/StaffReportResource', $body['properties']['data']['items']['$ref']);
        foreach (['author', 'assignee', 'upvotes_count'] as $field) {
            $this->assertContains($field, $docs->json('components.schemas.StaffReportResource.required'));
        }
    }
}
