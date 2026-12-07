<?php

namespace Tests\Feature\Api\V1;

use App\Actions\FollowReport;
use App\Actions\SubmitReport;
use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\ReportStatusChange;
use App\Models\User;
use App\ValueObjects\Point;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ReportFollowTest extends TestCase
{
    use RefreshDatabase;

    private function follow(Report $report): string
    {
        return "/api/v1/reports/{$report->id}/follow";
    }

    public function test_user_can_follow_a_report(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->follow($report))
            ->assertCreated()
            ->assertExactJson(['data' => ['report_id' => $report->id, 'is_following' => true]]);

        $this->assertDatabaseHas('report_followers', ['report_id' => $report->id, 'user_id' => $user->id]);
    }

    public function test_following_twice_is_idempotent(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->follow($report))->assertCreated();
        $this->actingAs($user, 'web')->postJson($this->follow($report))
            ->assertOk()
            ->assertExactJson(['data' => ['report_id' => $report->id, 'is_following' => true]]);

        $this->assertDatabaseCount('report_followers', 1);
    }

    public function test_action_reports_whether_the_follow_was_added(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create();
        $action = app(FollowReport::class);

        $this->assertTrue($action->follow($report, $user));
        $this->assertFalse($action->follow($report, $user));
        $this->assertSame(1, $report->followers()->count());
    }

    public function test_user_can_unfollow(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $report = Report::factory()->create();
        $report->followers()->attach([$user->id, $other->id]);

        $this->actingAs($user, 'web')->deleteJson($this->follow($report))->assertNoContent();

        $this->assertDatabaseMissing('report_followers', ['report_id' => $report->id, 'user_id' => $user->id]);
        $this->assertDatabaseHas('report_followers', ['report_id' => $report->id, 'user_id' => $other->id]);
        $this->actingAs($user, 'web')->getJson("/api/v1/reports/{$report->id}")->assertJsonPath('data.is_following', false);
    }

    public function test_unfollowing_a_report_that_is_not_followed_is_idempotent(): void
    {
        $this->actingAs(User::factory()->create(), 'web')
            ->deleteJson($this->follow(Report::factory()->create()))
            ->assertNoContent();
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function publicStatuses(): array
    {
        return [
            'submitted' => [ReportStatus::Submitted],
            'accepted' => [ReportStatus::Accepted],
            'assigned' => [ReportStatus::Assigned],
            'in_progress' => [ReportStatus::InProgress],
            'resolved' => [ReportStatus::Resolved],
        ];
    }

    #[DataProvider('publicStatuses')]
    public function test_every_public_report_can_be_followed_and_unfollowed(ReportStatus $status): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->withStatus($status)->create();

        $this->actingAs($user, 'web')->postJson($this->follow($report))->assertCreated();
        $this->actingAs($user, 'web')->deleteJson($this->follow($report))->assertNoContent();
    }

    public function test_staff_can_follow_too(): void
    {
        $this->actingAs(User::factory()->officer()->create(), 'web')
            ->postJson($this->follow(Report::factory()->create()))
            ->assertCreated();
    }

    public function test_rejected_report_responds_404(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->withStatus(ReportStatus::Rejected)->create();

        $this->actingAs($user, 'web')->postJson($this->follow($report))->assertNotFound();
        $this->actingAs($user, 'web')->deleteJson($this->follow($report))->assertNotFound();

        $this->assertDatabaseCount('report_followers', 0);
    }

    public function test_unknown_report_responds_404(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->postJson('/api/v1/reports/999999/follow')->assertNotFound();
        $this->actingAs($user, 'web')->postJson('/api/v1/reports/abc/follow')->assertNotFound();
    }

    public function test_guest_gets_401(): void
    {
        $report = Report::factory()->create();

        $this->postJson($this->follow($report))->assertUnauthorized();
        $this->deleteJson($this->follow($report))->assertUnauthorized();

        $this->assertDatabaseCount('report_followers', 0);
    }

    public function test_inactive_user_gets_403(): void
    {
        $user = User::factory()->inactive()->create();
        $report = Report::factory()->create();

        $this->actingAs($user, 'web')->postJson($this->follow($report))
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');
        $this->actingAs($user, 'web')->deleteJson($this->follow($report))->assertForbidden();

        $this->assertDatabaseCount('report_followers', 0);
    }

    public function test_author_follows_the_report_automatically(): void
    {
        $author = User::factory()->create();
        $category = Category::factory()->create();

        $this->actingAs($author, 'web')->postJson('/api/v1/reports', [
            'category_id' => $category->id,
            'lat' => 51.21,
            'lng' => 16.16,
            'description' => 'Uszkodzona ławka w parku.',
        ])->assertCreated()->assertJsonPath('data.is_following', true);

        $report = Report::query()->sole();
        $this->assertDatabaseHas('report_followers', ['report_id' => $report->id, 'user_id' => $author->id]);
        $this->assertDatabaseCount('report_followers', 1);
        $this->getJson("/api/v1/reports/{$report->id}")->assertJsonPath('data.is_following', true);
    }

    public function test_author_follow_is_rolled_back_with_the_report(): void
    {
        $author = User::factory()->create();
        $category = Category::factory()->create();
        ReportStatusChange::creating(fn () => throw new RuntimeException('history write failed'));

        try {
            app(SubmitReport::class)->handle($author, $category->id, new Point(51.2, 16.16), 'Opis zgłoszenia testowego.');
            $this->fail('Expected the history write to fail.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('report_followers', 0);
    }

    public function test_report_details_show_is_following_per_viewer(): void
    {
        $follower = User::factory()->create();
        $report = Report::factory()->create();
        $report->followers()->attach($follower);

        $this->getJson("/api/v1/reports/{$report->id}")->assertJsonPath('data.is_following', false);
        $this->actingAs($follower, 'web')->getJson("/api/v1/reports/{$report->id}")->assertJsonPath('data.is_following', true);
        $this->actingAs(User::factory()->create(), 'web')->getJson("/api/v1/reports/{$report->id}")->assertJsonPath('data.is_following', false);
    }

    public function test_openapi_documents_the_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $post = $docs->json('paths./v1/reports/{report}/follow.post');
        $delete = $docs->json('paths./v1/reports/{report}/follow.delete');

        $this->assertNotNull($post, 'POST /v1/reports/{report}/follow is missing from the OpenAPI document');
        $this->assertNotNull($delete, 'DELETE /v1/reports/{report}/follow is missing from the OpenAPI document');
        $this->assertArrayNotHasKey('security', $post, 'requires the session cookie (global security)');
        foreach (['201', '200'] as $status) {
            $this->assertSame(
                '#/components/schemas/ReportFollowResource',
                $post['responses'][$status]['content']['application/json']['schema']['properties']['data']['$ref'],
            );
        }
        foreach (['401', '403', '404'] as $status) {
            $this->assertArrayHasKey($status, $post['responses']);
            $this->assertArrayHasKey($status, $delete['responses']);
        }
        $this->assertArrayHasKey('204', $delete['responses']);
        $this->assertSame(['report_id', 'is_following'], $docs->json('components.schemas.ReportFollowResource.required'));
        $this->assertSame('boolean', $docs->json('components.schemas.ReportResource.properties.is_following.type'));
    }
}
