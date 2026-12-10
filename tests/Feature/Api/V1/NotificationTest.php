<?php

namespace Tests\Feature\Api\V1;

use App\Actions\ChangeReportStatus;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportStatusChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function notification(User $user, ?string $readAt = null, string $createdAt = '2026-12-01 10:00:00', array $data = ['report_id' => 1]): DatabaseNotification
    {
        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => ReportStatusChangedNotification::class,
            'data' => $data,
            'read_at' => $readAt === null ? null : Carbon::parse($readAt, 'UTC'),
            'created_at' => Carbon::parse($createdAt, 'UTC'),
            'updated_at' => Carbon::parse($createdAt, 'UTC'),
        ]);

        return $notification;
    }

    public function test_user_sees_a_notification_created_by_a_status_change(): void
    {
        config(['menel.frontend_url' => 'http://spa.menel.test']);
        $report = Report::factory()->create();
        $report->followers()->attach($this->user->id);
        Carbon::setTestNow('2026-12-09 12:00:00');
        $this->app->make(ChangeReportStatus::class)->handle($report, ReportStatus::Accepted, User::factory()->officer()->create());
        Carbon::setTestNow();

        $notification = $this->user->notifications()->sole();

        $this->actingAs($this->user, 'web')
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'per_page', 'total', 'unread_count']])
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data', [[
                'id' => $notification->id,
                'type' => 'report_status_changed',
                'data' => [
                    'report_id' => $report->id,
                    'category' => $report->category->name,
                    'old_status' => 'submitted',
                    'new_status' => 'accepted',
                    'status_label' => 'Przyjęte',
                    'reason' => null,
                    'url' => "http://spa.menel.test/reports/{$report->id}",
                ],
                'read_at' => null,
                'created_at' => '2026-12-09T12:00:00+00:00',
            ]]);
    }

    public function test_only_own_notifications_are_listed_newest_first(): void
    {
        $older = $this->notification($this->user, createdAt: '2026-12-01 10:00:00');
        $newer = $this->notification($this->user, readAt: '2026-12-03 09:00:00', createdAt: '2026-12-02 10:00:00');
        $this->notification(User::factory()->create());

        $this->actingAs($this->user, 'web')
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$newer->id, $older->id])
            ->assertJsonPath('data.0.read_at', '2026-12-03T09:00:00+00:00')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread_count', 1);
    }

    public function test_list_is_paginated_by_15_and_unread_count_covers_all_pages(): void
    {
        for ($i = 1; $i <= 17; $i++) {
            $this->notification($this->user, createdAt: "2026-11-{$i} 10:00:00");
        }
        $this->notification($this->user, readAt: '2026-12-05 10:00:00', createdAt: '2026-10-01 10:00:00');

        $this->actingAs($this->user, 'web')
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 18)
            ->assertJsonPath('meta.unread_count', 17);

        $this->actingAs($this->user, 'web')
            ->getJson('/api/v1/me/notifications?page=2')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.unread_count', 17);
    }

    public function test_empty_list(): void
    {
        $this->actingAs($this->user, 'web')
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.unread_count', 0);
    }

    public function test_invalid_page_is_rejected(): void
    {
        $this->actingAs($this->user, 'web')
            ->getJson('/api/v1/me/notifications?page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('page');
    }

    public function test_marking_all_as_read_touches_only_own_unread_notifications(): void
    {
        Carbon::setTestNow('2026-12-09 15:00:00');
        $first = $this->notification($this->user);
        $second = $this->notification($this->user);
        $alreadyRead = $this->notification($this->user, readAt: '2026-12-02 08:00:00');
        $foreign = $this->notification(User::factory()->create());

        $this->actingAs($this->user, 'web')
            ->postJson('/api/v1/me/notifications/read')
            ->assertNoContent();

        $this->assertSame('2026-12-09 15:00:00', $first->fresh()?->read_at?->toDateTimeString());
        $this->assertSame('2026-12-09 15:00:00', $second->fresh()?->read_at?->toDateTimeString());
        $this->assertSame('2026-12-02 08:00:00', $alreadyRead->fresh()?->read_at?->toDateTimeString(), 'An earlier read_at is kept');
        $this->assertNull($foreign->fresh()?->read_at);

        $this->actingAs($this->user, 'web')
            ->getJson('/api/v1/me/notifications')
            ->assertJsonPath('meta.unread_count', 0);
    }

    public function test_marking_selected_notifications_as_read(): void
    {
        $selected = $this->notification($this->user);
        $other = $this->notification($this->user);

        $this->actingAs($this->user, 'web')
            ->postJson('/api/v1/me/notifications/read', ['ids' => [$selected->id]])
            ->assertNoContent();

        $this->assertNotNull($selected->fresh()?->read_at);
        $this->assertNull($other->fresh()?->read_at);
    }

    public function test_another_users_notification_cannot_be_marked(): void
    {
        $own = $this->notification($this->user);
        $foreign = $this->notification(User::factory()->create());

        $this->actingAs($this->user, 'web')
            ->postJson('/api/v1/me/notifications/read', ['ids' => [$own->id, $foreign->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ids.1');

        // The whole request is rejected: nothing is marked.
        $this->assertNull($own->fresh()?->read_at);
        $this->assertNull($foreign->fresh()?->read_at);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function invalidIds(): array
    {
        return [
            'not an array' => ['abc', 'ids'],
            'empty array' => [[], 'ids'],
            'not a uuid' => [['123'], 'ids.0'],
            'unknown uuid' => [['9b2f6c1e-1d2a-4c3b-8e4f-5a6b7c8d9e0f'], 'ids.0'],
            'duplicates' => [['DUPLICATE', 'DUPLICATE'], 'ids.0'],
        ];
    }

    #[DataProvider('invalidIds')]
    public function test_invalid_ids_are_rejected(mixed $ids, string $field): void
    {
        $own = $this->notification($this->user);
        if (is_array($ids)) {
            $ids = array_map(fn (string $id): string => $id === 'DUPLICATE' ? $own->id : $id, $ids);
        }

        $this->actingAs($this->user, 'web')
            ->postJson('/api/v1/me/notifications/read', ['ids' => $ids])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertNull($own->fresh()?->read_at);
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/v1/me/notifications')->assertUnauthorized();
        $this->postJson('/api/v1/me/notifications/read')->assertUnauthorized();
    }

    public function test_inactive_user_gets_403(): void
    {
        $inactive = User::factory()->inactive()->create();
        $notification = $this->notification($inactive);

        $this->actingAs($inactive, 'web')->getJson('/api/v1/me/notifications')->assertForbidden();
        $this->actingAs($inactive, 'web')->postJson('/api/v1/me/notifications/read')->assertForbidden();

        $this->assertNull($notification->fresh()?->read_at);
    }

    public function test_openapi_documents_both_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();

        $list = $docs->json('paths./v1/me/notifications.get');
        $this->assertNotNull($list, 'GET /v1/me/notifications is missing from the OpenAPI document');
        foreach (['200', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $list['responses'], "GET: response {$status} is not documented");
        }
        $this->assertContains('unread_count', $list['responses']['200']['content']['application/json']['schema']['properties']['meta']['required']);
        $this->assertSame(['id', 'type', 'data', 'read_at', 'created_at'], $docs->json('components.schemas.NotificationResource.required'));

        $read = $docs->json('paths./v1/me/notifications/read.post');
        $this->assertNotNull($read, 'POST /v1/me/notifications/read is missing from the OpenAPI document');
        foreach (['204', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $read['responses'], "POST: response {$status} is not documented");
        }
        $this->assertArrayHasKey('ids', $docs->json('components.schemas.MarkNotificationsAsReadRequest.properties'));
    }
}
