<?php

namespace Tests\Feature\Api\V1;

use App\Actions\UpvoteReport;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportUpvoteTest extends TestCase
{
    use RefreshDatabase;

    private function upvote(Report $report): string
    {
        return "/api/v1/reports/{$report->id}/upvote";
    }

    public function test_resident_can_upvote_a_report(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->upvote($report))
            ->assertCreated()
            ->assertExactJson(['data' => ['report_id' => $report->id, 'upvotes_count' => 1, 'has_upvoted' => true]]);

        $this->assertDatabaseHas('report_upvotes', ['report_id' => $report->id, 'user_id' => $user->id]);
    }

    public function test_double_upvote_is_idempotent(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->upvote($report))->assertCreated();
        $this->actingAs($user, 'web')->postJson($this->upvote($report))
            ->assertOk()
            ->assertExactJson(['data' => ['report_id' => $report->id, 'upvotes_count' => 1, 'has_upvoted' => true]]);

        $this->assertDatabaseCount('report_upvotes', 1);
    }

    public function test_action_reports_whether_the_upvote_was_added(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create();
        $action = app(UpvoteReport::class);

        $this->assertTrue($action->add($report, $user));
        $this->assertFalse($action->add($report, $user));
        $this->assertSame(1, $report->upvoters()->count());
    }

    public function test_upvotes_of_several_users_are_counted(): void
    {
        $report = Report::factory()->create();
        $report->upvoters()->attach(User::factory()->count(2)->create());
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->upvote($report))
            ->assertCreated()
            ->assertJsonPath('data.upvotes_count', 3);
    }

    public function test_user_can_remove_the_upvote(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $report = Report::factory()->create();
        $report->upvoters()->attach([$user->id, $other->id]);

        $this->actingAs($user, 'web')->deleteJson($this->upvote($report))->assertNoContent();

        $this->assertDatabaseMissing('report_upvotes', ['report_id' => $report->id, 'user_id' => $user->id]);
        $this->assertDatabaseHas('report_upvotes', ['report_id' => $report->id, 'user_id' => $other->id]);
        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertJsonPath('data.upvotes_count', 1)
            ->assertJsonPath('data.has_upvoted', false);
    }

    public function test_removing_a_missing_upvote_is_idempotent(): void
    {
        $report = Report::factory()->create();
        $report->upvoters()->attach(User::factory()->create());

        $this->actingAs(User::factory()->create(), 'web')->deleteJson($this->upvote($report))->assertNoContent();

        $this->assertDatabaseCount('report_upvotes', 1);
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function openStatuses(): array
    {
        return [
            'submitted' => [ReportStatus::Submitted],
            'accepted' => [ReportStatus::Accepted],
            'assigned' => [ReportStatus::Assigned],
            'in_progress' => [ReportStatus::InProgress],
        ];
    }

    #[DataProvider('openStatuses')]
    public function test_open_reports_can_be_upvoted(ReportStatus $status): void
    {
        $report = Report::factory()->withStatus($status)->create();

        $this->actingAs(User::factory()->create(), 'web')->postJson($this->upvote($report))->assertCreated();
    }

    public function test_staff_can_upvote_too(): void
    {
        $report = Report::factory()->create();

        $this->actingAs(User::factory()->officer()->create(), 'web')->postJson($this->upvote($report))->assertCreated();
    }

    public function test_resolved_report_cannot_be_upvoted(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Resolved)->create();

        $this->actingAs(User::factory()->create(), 'web')->postJson($this->upvote($report))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Upvotes cannot be changed on a resolved or rejected report.']);

        $this->assertDatabaseCount('report_upvotes', 0);
    }

    public function test_upvote_on_a_resolved_report_cannot_be_removed(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create();
        $report->upvoters()->attach($user);
        $report->forceFill(['status' => ReportStatus::Resolved, 'resolved_at' => now()])->save();

        $this->actingAs($user, 'web')->deleteJson($this->upvote($report))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertDatabaseHas('report_upvotes', ['report_id' => $report->id, 'user_id' => $user->id]);
    }

    public function test_rejected_report_responds_404(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Rejected)->create();
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->upvote($report))->assertNotFound();
        $this->actingAs($user, 'web')->deleteJson($this->upvote($report))->assertNotFound();

        $this->assertDatabaseCount('report_upvotes', 0);
    }

    public function test_unknown_report_responds_404(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->postJson('/api/v1/reports/999999/upvote')->assertNotFound();
        $this->actingAs($user, 'web')->postJson('/api/v1/reports/abc/upvote')->assertNotFound();
    }

    public function test_guest_gets_401(): void
    {
        $report = Report::factory()->create();

        $this->postJson($this->upvote($report))->assertUnauthorized();
        $this->deleteJson($this->upvote($report))->assertUnauthorized();

        $this->assertDatabaseCount('report_upvotes', 0);
    }

    public function test_inactive_user_gets_403(): void
    {
        $user = User::factory()->inactive()->create();
        $report = Report::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->upvote($report))
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');
        $this->actingAs($user, 'web')->deleteJson($this->upvote($report))->assertForbidden();

        $this->assertDatabaseCount('report_upvotes', 0);
    }

    public function test_report_details_show_the_count_and_the_viewers_upvote(): void
    {
        $upvoter = User::factory()->create();
        $report = Report::factory()->create();
        $report->upvoters()->attach([$upvoter->id, User::factory()->create()->id]);

        $this->getJson("/api/v1/reports/{$report->id}")
            ->assertJsonPath('data.upvotes_count', 2)
            ->assertJsonPath('data.has_upvoted', false);

        $this->actingAs($upvoter, 'web')->getJson("/api/v1/reports/{$report->id}")
            ->assertJsonPath('data.upvotes_count', 2)
            ->assertJsonPath('data.has_upvoted', true);

        $this->actingAs(User::factory()->create(), 'web')->getJson("/api/v1/reports/{$report->id}")
            ->assertJsonPath('data.has_upvoted', false);
    }

    public function test_map_markers_include_the_upvote_count(): void
    {
        $popular = Report::factory()->at(51.20, 16.16)->create();
        $popular->upvoters()->attach(User::factory()->count(3)->create());
        $quiet = Report::factory()->at(51.21, 16.17)->create();

        $markers = collect($this->getJson('/api/v1/reports?bbox=16.05,51.15,16.28,51.26')->assertOk()->json('data'))
            ->pluck('upvotes_count', 'id');

        $this->assertSame([$popular->id => 3, $quiet->id => 0], $markers->sortKeys()->all());
    }

    public function test_openapi_documents_the_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $post = $docs->json('paths./v1/reports/{report}/upvote.post');
        $delete = $docs->json('paths./v1/reports/{report}/upvote.delete');

        $this->assertNotNull($post, 'POST /v1/reports/{report}/upvote is missing from the OpenAPI document');
        $this->assertNotNull($delete, 'DELETE /v1/reports/{report}/upvote is missing from the OpenAPI document');
        $this->assertArrayNotHasKey('security', $post, 'requires the session cookie (global security)');
        foreach (['401', '403', '404', '422'] as $status) {
            $this->assertArrayHasKey($status, $post['responses']);
            $this->assertArrayHasKey($status, $delete['responses']);
        }
        $this->assertArrayHasKey('204', $delete['responses']);
        foreach (['201', '200'] as $status) {
            $this->assertSame(
                '#/components/schemas/ReportUpvoteResource',
                $post['responses'][$status]['content']['application/json']['schema']['properties']['data']['$ref'],
            );
        }
        $this->assertSame(['report_id', 'upvotes_count', 'has_upvoted'], $docs->json('components.schemas.ReportUpvoteResource.required'));
        $this->assertSame('integer', $docs->json('components.schemas.ReportResource.properties.upvotes_count.type'));
        $this->assertSame('boolean', $docs->json('components.schemas.ReportResource.properties.has_upvoted.type'));
        $this->assertSame('integer', $docs->json('components.schemas.ReportMarkerResource.properties.upvotes_count.type'));
    }
}
