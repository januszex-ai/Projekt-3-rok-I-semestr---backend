<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportCommentTest extends TestCase
{
    use RefreshDatabase;

    private function url(Report $report): string
    {
        return "/api/v1/reports/{$report->id}/comments";
    }

    public function test_officer_posts_a_comment(): void
    {
        $officer = User::factory()->officer()->create();
        $report = Report::factory()->create();

        $response = $this->actingAs($officer, 'web')
            ->postJson($this->url($report), ['body' => 'Zgłoszenie przekazane do MPWiK.']);

        $comment = ReportComment::query()->sole();
        $response->assertCreated()->assertExactJson(['data' => [
            'id' => $comment->id,
            'body' => 'Zgłoszenie przekazane do MPWiK.',
            'author' => 'Urząd',
            'created_at' => $comment->created_at?->toIso8601String(),
        ]]);
        $this->assertSame($report->id, $comment->report_id);
        $this->assertSame($officer->id, $comment->author_id);
    }

    public function test_admin_posts_a_comment(): void
    {
        $this->actingAs(User::factory()->admin()->create(), 'web')
            ->postJson($this->url(Report::factory()->create()), ['body' => 'Komentarz administratora.'])
            ->assertCreated();
    }

    public function test_resident_gets_403(): void
    {
        $author = User::factory()->create();
        $report = Report::factory()->for($author, 'author')->create();

        $this->actingAs($author, 'web')->postJson($this->url($report), ['body' => 'Też chcę skomentować.'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only city staff can post official comments.');

        $this->assertDatabaseCount('report_comments', 0);
    }

    public function test_inactive_officer_gets_403(): void
    {
        $this->actingAs(User::factory()->officer()->inactive()->create(), 'web')
            ->postJson($this->url(Report::factory()->create()), ['body' => 'Komentarz.'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your account is inactive.');

        $this->assertDatabaseCount('report_comments', 0);
    }

    public function test_guest_cannot_post(): void
    {
        $this->postJson($this->url(Report::factory()->create()), ['body' => 'Komentarz.'])->assertUnauthorized();

        $this->assertDatabaseCount('report_comments', 0);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidBodies(): array
    {
        return [
            'missing' => [null],
            'only whitespace' => ['   '],
            'too long' => [str_repeat('a', 2001)],
            'not a string' => [['a' => 'b']],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function test_invalid_body_is_rejected(mixed $body): void
    {
        $this->actingAs(User::factory()->officer()->create(), 'web')
            ->postJson($this->url(Report::factory()->create()), ['body' => $body])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('body');

        $this->assertDatabaseCount('report_comments', 0);
    }

    public function test_body_of_2000_characters_is_accepted(): void
    {
        $this->actingAs(User::factory()->officer()->create(), 'web')
            ->postJson($this->url(Report::factory()->create()), ['body' => str_repeat('ą', 2000)])
            ->assertCreated();
    }

    public function test_body_is_plain_text_and_html_is_never_interpreted(): void
    {
        $body = '<script>alert("x")</script> Naprawa <b>jutro</b> & "pojutrze" < 3 dni';

        $this->actingAs(User::factory()->officer()->create(), 'web')
            ->postJson($this->url(Report::factory()->create()), ['body' => $body])
            ->assertCreated()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('data.body', $body);

        // Stored verbatim (not stripped, not entity-encoded) and returned as a JSON string, never as markup.
        $this->assertSame($body, ReportComment::query()->sole()->body);
        $this->getJson($this->url(Report::query()->sole()))->assertJsonPath('data.0.body', $body);
    }

    public function test_guest_reads_comments_oldest_first_without_the_staff_identity(): void
    {
        $officer = User::factory()->officer()->create(['name' => 'Anna Urzędniczka', 'email' => 'anna@urzad.example']);
        $report = Report::factory()->create();
        $second = ReportComment::factory()->for($report)->for($officer, 'author')
            ->create(['created_at' => Carbon::parse('2026-12-02 09:00:00', 'UTC')]);
        $first = ReportComment::factory()->for($report)->for($officer, 'author')
            ->create(['created_at' => Carbon::parse('2026-12-01 09:00:00', 'UTC')]);
        ReportComment::factory()->create(); // another report's comment

        $response = $this->getJson($this->url($report))->assertOk();

        $this->assertSame([$first->id, $second->id], array_column($response->json('data'), 'id'));
        $response->assertJsonPath('data.0.author', 'Urząd')
            ->assertJsonPath('data.0.created_at', '2026-12-01T09:00:00+00:00')
            ->assertJsonPath('meta.total', 2);
        $this->assertStringNotContainsString('Anna', $response->getContent());
        $this->assertStringNotContainsString('anna@urzad.example', $response->getContent());
        $response->assertJsonMissingPath('data.0.author_id');
    }

    public function test_comments_are_paginated_by_15(): void
    {
        $report = Report::factory()->create();
        ReportComment::factory()->count(16)->for($report)->create();

        $this->getJson($this->url($report))->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2);
        $this->getJson($this->url($report).'?page=2')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_empty_list(): void
    {
        $this->getJson($this->url(Report::factory()->create()))->assertOk()->assertJsonPath('data', []);
    }

    public function test_comments_on_a_rejected_report_respond_404_for_guests_and_residents(): void
    {
        $report = Report::factory()->withStatus(ReportStatus::Rejected)->create();
        ReportComment::factory()->for($report)->create();

        $this->getJson($this->url($report))->assertNotFound();
        $this->actingAs(User::factory()->create(), 'web')->getJson($this->url($report))->assertNotFound();
    }

    public function test_staff_see_and_add_comments_on_a_rejected_report(): void
    {
        $officer = User::factory()->officer()->create();
        $report = Report::factory()->withStatus(ReportStatus::Rejected)->create();
        ReportComment::factory()->for($report)->create();

        $this->actingAs($officer, 'web')->getJson($this->url($report))->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($officer, 'web')->postJson($this->url($report), ['body' => 'Uzasadnienie odrzucenia.'])->assertCreated();
    }

    public function test_unknown_report_responds_404(): void
    {
        $this->getJson('/api/v1/reports/999999/comments')->assertNotFound();
        $this->actingAs(User::factory()->officer()->create(), 'web')
            ->postJson('/api/v1/reports/999999/comments', ['body' => 'Komentarz.'])
            ->assertNotFound();
    }

    public function test_openapi_documents_the_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $get = $docs->json('paths./v1/reports/{report}/comments.get');
        $post = $docs->json('paths./v1/reports/{report}/comments.post');

        $this->assertNotNull($get, 'GET /v1/reports/{report}/comments is missing from the OpenAPI document');
        $this->assertNotNull($post, 'POST /v1/reports/{report}/comments is missing from the OpenAPI document');
        $this->assertSame([], $get['security']);
        $this->assertArrayHasKey('200', $get['responses']);
        $this->assertArrayHasKey('404', $get['responses']);
        $this->assertEqualsCanonicalizing(['data', 'links', 'meta'], $get['responses']['200']['content']['application/json']['schema']['required']);
        $this->assertArrayNotHasKey('security', $post, 'requires the session cookie (global security)');
        foreach (['201', '401', '403', '404', '422'] as $status) {
            $this->assertArrayHasKey($status, $post['responses']);
        }
        $this->assertSame('#/components/schemas/StoreReportCommentRequest', $post['requestBody']['content']['application/json']['schema']['$ref']);
        $this->assertSame(2000, $docs->json('components.schemas.StoreReportCommentRequest.properties.body.maxLength'));
        $this->assertSame(['id', 'body', 'author', 'created_at'], $docs->json('components.schemas.ReportCommentResource.required'));
    }
}
