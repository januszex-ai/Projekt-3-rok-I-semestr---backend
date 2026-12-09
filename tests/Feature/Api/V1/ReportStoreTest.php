<?php

namespace Tests\Feature\Api\V1;

use App\Actions\SubmitReport;
use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\ReportStatusChange;
use App\Models\User;
use App\ValueObjects\Point;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReportStoreTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'category_id' => $this->category->id,
            'lat' => 51.2101234,
            'lng' => 16.1612345,
            'description' => 'Latarnia przy ul. Złotoryjskiej nie świeci od tygodnia.',
        ], $overrides);
    }

    public function test_resident_can_submit_a_report(): void
    {
        $author = User::factory()->create();

        $response = $this->actingAs($author, 'web')->postJson('/api/v1/reports', $this->payload());

        $report = Report::query()->sole();
        $response->assertCreated()
            ->assertExactJson(['data' => [
                'id' => $report->id,
                'category' => [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'slug' => $this->category->slug,
                    'icon' => $this->category->icon,
                ],
                'status' => 'submitted',
                'description' => 'Latarnia przy ul. Złotoryjskiej nie świeci od tygodnia.',
                'lat' => 51.2101234,
                'lng' => 16.1612345,
                'upvotes_count' => 0,
                'has_upvoted' => false,
                'is_following' => true, // the author follows automatically
                'photos' => [],
                'after_fix_photos' => [],
                // The first history entry is written by the submission itself.
                'history' => [
                    ['status' => 'submitted', 'changed_at' => $report->created_at->toIso8601String()],
                ],
                'created_at' => $report->created_at->toIso8601String(),
            ]]);

        $this->assertSame($author->id, $report->author_id);
        $this->assertSame(ReportStatus::Submitted, $report->status);
        $this->assertNull($report->assigned_to_id);

        // Coordinates are stored with the correct axis order (checked by MySQL itself).
        $stored = DB::selectOne('SELECT ST_Latitude(location) AS lat, ST_Longitude(location) AS lng FROM reports WHERE id = ?', [$report->id]);
        $this->assertEqualsWithDelta(51.2101234, $stored->lat, 1e-7);
        $this->assertEqualsWithDelta(16.1612345, $stored->lng, 1e-7);
    }

    public function test_the_first_status_history_row_is_written(): void
    {
        $author = User::factory()->create();

        $this->actingAs($author, 'web')->postJson('/api/v1/reports', $this->payload())->assertCreated();

        $history = ReportStatusChange::query()->sole();
        $this->assertSame(Report::query()->sole()->id, $history->report_id);
        $this->assertNull($history->old_status);
        $this->assertSame(ReportStatus::Submitted, $history->new_status);
        $this->assertSame($author->id, $history->actor_id);
        $this->assertNull($history->reason);
    }

    public function test_staff_can_submit_a_report_too(): void
    {
        $this->actingAs(User::factory()->officer()->create(), 'web')
            ->postJson('/api/v1/reports', $this->payload())
            ->assertCreated();
    }

    public function test_client_cannot_set_author_status_or_assignee(): void
    {
        $author = User::factory()->create();
        $other = User::factory()->officer()->create();

        $this->actingAs($author, 'web')->postJson('/api/v1/reports', $this->payload([
            'author_id' => $other->id,
            'status' => 'resolved',
            'assigned_to_id' => $other->id,
            'rejection_reason' => 'x',
        ]))->assertCreated()->assertJsonPath('data.status', 'submitted');

        $this->assertDatabaseHas('reports', [
            'author_id' => $author->id,
            'status' => 'submitted',
            'assigned_to_id' => null,
            'rejection_reason' => null,
        ]);
    }

    public function test_new_report_is_publicly_visible(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->postJson('/api/v1/reports', $this->payload())->assertCreated();
        $id = Report::query()->sole()->id;

        auth('web')->logout();
        $this->getJson("/api/v1/reports/{$id}")->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->getJson('/api/v1/reports?bbox=16.05,51.15,16.28,51.26')->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_guest_gets_401(): void
    {
        $this->postJson('/api/v1/reports', $this->payload())->assertUnauthorized();

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_inactive_user_gets_403(): void
    {
        $this->actingAs(User::factory()->inactive()->create(), 'web')
            ->postJson('/api/v1/reports', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');

        $this->assertDatabaseCount('reports', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'missing category' => [['category_id' => null], 'category_id'],
            'unknown category' => [['category_id' => 999999], 'category_id'],
            'non-integer category' => [['category_id' => 'lighting'], 'category_id'],
            'missing lat' => [['lat' => null], 'lat'],
            'missing lng' => [['lng' => null], 'lng'],
            'non-numeric lat' => [['lat' => 'north'], 'lat'],
            'point south of Legnica (Wrocław)' => [['lat' => 51.1079, 'lng' => 17.0385], 'lat'],
            'point east of Legnica' => [['lng' => 16.3], 'lng'],
            'swapped coordinates' => [['lat' => 16.1612345, 'lng' => 51.2101234], 'lat'],
            'missing description' => [['description' => null], 'description'],
            'description too short' => [['description' => str_repeat('a', 9)], 'description'],
            'description only short after trimming' => [['description' => '   krótko   '], 'description'],
            'description too long' => [['description' => str_repeat('a', 1001)], 'description'],
            'description not a string' => [['description' => ['a' => 'b']], 'description'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_rejected(array $overrides, string $field): void
    {
        $this->actingAs(User::factory()->create(), 'web')
            ->postJson('/api/v1/reports', $this->payload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('report_status_changes', 0);
    }

    public function test_inactive_category_is_rejected(): void
    {
        $inactive = Category::factory()->inactive()->create();

        $this->actingAs(User::factory()->create(), 'web')
            ->postJson('/api/v1/reports', $this->payload(['category_id' => $inactive->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id' => 'The selected category does not exist or is not active.']);
    }

    public function test_points_on_the_bounding_box_edges_and_description_limits_are_accepted(): void
    {
        $user = User::factory()->create();
        $bbox = config('menel.bbox');

        $this->actingAs($user, 'web')
            ->postJson('/api/v1/reports', $this->payload(['lat' => $bbox['min_lat'], 'lng' => $bbox['min_lng'], 'description' => str_repeat('a', 10)]))
            ->assertCreated();
        $this->actingAs($user, 'web')
            ->postJson('/api/v1/reports', $this->payload(['lat' => $bbox['max_lat'], 'lng' => $bbox['max_lng'], 'description' => str_repeat('a', 1000)]))
            ->assertCreated();
    }

    public function test_report_and_history_are_saved_atomically(): void
    {
        ReportStatusChange::creating(fn () => throw new RuntimeException('history write failed'));

        try {
            app(SubmitReport::class)->handle(User::factory()->create(), $this->category->id, new Point(51.2, 16.16), 'Opis zgłoszenia testowego.');
            $this->fail('Expected the history write to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame('history write failed', $e->getMessage());
        }

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_openapi_documents_the_endpoint(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $operation = $docs->json('paths./v1/reports.post');

        $this->assertArrayNotHasKey('security', $operation, 'requires the session cookie (global security)');
        foreach (['201', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $operation['responses']);
        }
        // File uploads (`photos[]`, B033) make Scramble document the body as multipart/form-data.
        $this->assertSame('#/components/schemas/StoreReportRequest', $operation['requestBody']['content']['multipart/form-data']['schema']['$ref']);
        $this->assertEqualsCanonicalizing(['category_id', 'lat', 'lng', 'description'], $docs->json('components.schemas.StoreReportRequest.required'));
        $this->assertSame((float) config('menel.bbox.min_lat'), (float) $docs->json('components.schemas.StoreReportRequest.properties.lat.minimum'));
    }
}
