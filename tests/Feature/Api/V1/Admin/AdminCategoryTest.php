<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>|null  $actual
     */
    private function assertSameValues(array $expected, ?array $actual): void
    {
        $this->assertNotNull($actual);
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    private function url(?Category $category = null): string
    {
        return $category === null ? '/api/v1/admin/categories' : "/api/v1/admin/categories/{$category->id}";
    }

    // --- GET ---------------------------------------------------------------------------------

    public function test_admin_lists_active_and_inactive_categories_with_report_counts(): void
    {
        $roads = Category::factory()->create(['name' => 'Drogi', 'slug' => 'drogi', 'icon' => 'road']);
        $benches = Category::factory()->inactive()->create(['name' => 'Ławki', 'slug' => 'lawki']);
        Report::factory()->count(2)->create(['category_id' => $roads->id]);

        $this->actingAs($this->admin)
            ->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('data.*.id', [$roads->id, $benches->id])
            ->assertJsonPath('data.0', [
                'id' => $roads->id,
                'name' => 'Drogi',
                'slug' => 'drogi',
                'icon' => 'road',
                'is_active' => true,
                'reports_count' => 2,
                'created_at' => $roads->created_at->toIso8601String(),
                'updated_at' => $roads->updated_at->toIso8601String(),
            ])
            ->assertJsonPath('data.1.is_active', false)
            ->assertJsonPath('data.1.reports_count', 0)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'last_page', 'total']]);
    }

    // --- POST --------------------------------------------------------------------------------

    public function test_admin_can_create_a_category(): void
    {
        $response = $this->actingAs($this->admin)
            ->postJson($this->url(), ['name' => 'Zieleń miejska', 'slug' => 'zielen', 'icon' => 'tree-pine'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Zieleń miejska')
            ->assertJsonPath('data.slug', 'zielen')
            ->assertJsonPath('data.icon', 'tree-pine')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.reports_count', 0);

        $id = $response->json('data.id');
        $this->assertDatabaseHas('categories', ['id' => $id, 'name' => 'Zieleń miejska', 'slug' => 'zielen', 'icon' => 'tree-pine', 'is_active' => true]);

        $entry = AuditLog::query()->sole();
        $this->assertSame(AuditAction::CategoryCreated, $entry->action);
        $this->assertSame('category', $entry->subject_type);
        $this->assertSame($id, $entry->subject_id);
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertNull($entry->old_values);
        // MySQL stores JSON objects with sorted keys, so compare key-order-independently (types stay strict).
        $this->assertSameValues(['name' => 'Zieleń miejska', 'slug' => 'zielen', 'icon' => 'tree-pine', 'is_active' => true], $entry->new_values);
    }

    public function test_slug_is_generated_from_the_name_when_missing(): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->url(), ['name' => 'Oświetlenie uliczne'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'oswietlenie-uliczne')
            ->assertJsonPath('data.icon', null);
    }

    public function test_category_can_be_created_inactive(): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->url(), ['name' => 'Wkrótce', 'is_active' => false])
            ->assertCreated()
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_duplicate_name_is_rejected_case_insensitively(): void
    {
        Category::factory()->create(['name' => 'Drogi', 'slug' => 'drogi']);

        $this->actingAs($this->admin)
            ->postJson($this->url(), ['name' => 'DROGI', 'slug' => 'drogi-2'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'])
            ->assertJsonMissingValidationErrors(['slug']);

        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_duplicate_slug_is_rejected(): void
    {
        Category::factory()->create(['name' => 'Drogi', 'slug' => 'drogi']);

        $this->actingAs($this->admin)
            ->postJson($this->url(), ['name' => 'Drogi gminne', 'slug' => 'drogi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_generated_slug_must_be_unique_too(): void
    {
        Category::factory()->create(['name' => 'Drogi', 'slug' => 'oswietlenie']);

        $this->actingAs($this->admin)
            ->postJson($this->url(), ['name' => 'Oświetlenie'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function invalidCreatePayloads(): array
    {
        return [
            'missing name' => [[], ['name', 'slug']],
            'name too long' => [['name' => str_repeat('a', 101), 'slug' => 'ok'], ['name']],
            'slug not kebab-case' => [['name' => 'Drogi', 'slug' => 'Drogi Gminne'], ['slug']],
            'icon not kebab-case' => [['name' => 'Drogi', 'icon' => 'Road Icon'], ['icon']],
            'icon too long' => [['name' => 'Drogi', 'icon' => str_repeat('a', 51)], ['icon']],
            'is_active not boolean' => [['name' => 'Drogi', 'is_active' => 'maybe'], ['is_active']],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $errors
     */
    #[DataProvider('invalidCreatePayloads')]
    public function test_invalid_create_payload_is_rejected(array $payload, array $errors): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->url(), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);

        $this->assertDatabaseCount('categories', 0);
    }

    // --- PATCH -------------------------------------------------------------------------------

    public function test_admin_can_update_a_category(): void
    {
        $category = Category::factory()->create(['name' => 'Drogi', 'slug' => 'drogi', 'icon' => 'road']);
        Report::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['name' => 'Drogi i chodniki', 'icon' => 'construction'])
            ->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.name', 'Drogi i chodniki')
            ->assertJsonPath('data.slug', 'drogi')
            ->assertJsonPath('data.icon', 'construction')
            ->assertJsonPath('data.reports_count', 1);

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Drogi i chodniki', 'slug' => 'drogi', 'icon' => 'construction']);

        $entry = AuditLog::query()->sole();
        $this->assertSame(AuditAction::CategoryUpdated, $entry->action);
        $this->assertSame($category->id, $entry->subject_id);
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertSameValues(['name' => 'Drogi', 'icon' => 'road'], $entry->old_values);
        $this->assertSameValues(['name' => 'Drogi i chodniki', 'icon' => 'construction'], $entry->new_values);
    }

    public function test_admin_can_change_the_slug_and_remove_the_icon(): void
    {
        $category = Category::factory()->create(['slug' => 'stary', 'icon' => 'road']);

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['slug' => 'nowy', 'icon' => null])
            ->assertOk()
            ->assertJsonPath('data.slug', 'nowy')
            ->assertJsonPath('data.icon', null);

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'slug' => 'nowy', 'icon' => null]);
    }

    public function test_admin_can_deactivate_a_category_with_reports(): void
    {
        $category = Category::factory()->create();
        $report = Report::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.reports_count', 1);

        // Retired, not deleted: the report keeps its category, residents no longer see it.
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'is_active' => false]);
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'category_id' => $category->id]);
        $this->getJson('/api/v1/categories')->assertOk()->assertJsonMissing(['id' => $category->id]);

        $entry = AuditLog::query()->sole();
        $this->assertSame(AuditAction::CategoryUpdated, $entry->action);
        $this->assertSame(['is_active' => true], $entry->old_values);
        $this->assertSame(['is_active' => false], $entry->new_values);
    }

    public function test_admin_can_reactivate_a_category(): void
    {
        $category = Category::factory()->inactive()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('data.0.id', $category->id);
    }

    public function test_categories_cannot_be_deleted(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->admin)
            ->deleteJson($this->url($category))
            ->assertStatus(405);

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_unchanged_values_write_no_audit_entry(): void
    {
        $category = Category::factory()->create(['name' => 'Drogi', 'is_active' => true]);

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['name' => 'Drogi', 'is_active' => true])
            ->assertOk();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_category_may_keep_its_own_name_and_slug(): void
    {
        $category = Category::factory()->create(['name' => 'Drogi', 'slug' => 'drogi']);

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['name' => 'Drogi', 'slug' => 'drogi', 'icon' => 'road'])
            ->assertOk()
            ->assertJsonPath('data.icon', 'road');
    }

    public function test_update_to_a_duplicate_name_is_rejected(): void
    {
        Category::factory()->create(['name' => 'Drogi', 'slug' => 'drogi']);
        $category = Category::factory()->create(['name' => 'Ławki', 'slug' => 'lawki']);

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['name' => 'drogi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Ławki']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_update_to_a_duplicate_slug_is_rejected(): void
    {
        Category::factory()->create(['slug' => 'drogi']);
        $category = Category::factory()->create(['slug' => 'lawki']);

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['slug' => 'drogi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_invalid_update_payload_is_rejected(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->admin)
            ->patchJson($this->url($category), ['name' => '', 'slug' => 'Not Kebab', 'icon' => 'Bad Icon', 'is_active' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'slug', 'icon', 'is_active']);
    }

    public function test_unknown_category_is_not_found(): void
    {
        $this->actingAs($this->admin)
            ->patchJson('/api/v1/admin/categories/999999', ['name' => 'X'])
            ->assertNotFound();
    }

    // --- Access ------------------------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function endpoints(): array
    {
        return ['list' => ['list'], 'create' => ['create'], 'update' => ['update']];
    }

    private function callEndpoint(string $endpoint, Category $category): TestResponse
    {
        return match ($endpoint) {
            'list' => $this->getJson($this->url()),
            'create' => $this->postJson($this->url(), ['name' => 'Nowa kategoria']),
            'update' => $this->patchJson($this->url($category), ['name' => 'Zmieniona']),
        };
    }

    #[DataProvider('endpoints')]
    public function test_officer_is_forbidden(string $endpoint): void
    {
        $category = Category::factory()->create(['name' => 'Drogi']);
        $this->actingAs(User::factory()->officer()->create());

        $this->callEndpoint($endpoint, $category)->assertForbidden();

        $this->assertDatabaseCount('categories', 1);
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Drogi']);
    }

    #[DataProvider('endpoints')]
    public function test_resident_is_forbidden(string $endpoint): void
    {
        $category = Category::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->callEndpoint($endpoint, $category)->assertForbidden();
    }

    #[DataProvider('endpoints')]
    public function test_inactive_admin_is_forbidden(string $endpoint): void
    {
        $category = Category::factory()->create();
        $this->actingAs(User::factory()->admin()->inactive()->create());

        $this->callEndpoint($endpoint, $category)->assertForbidden();
    }

    #[DataProvider('endpoints')]
    public function test_guest_is_unauthenticated(string $endpoint): void
    {
        $category = Category::factory()->create();

        $this->callEndpoint($endpoint, $category)->assertUnauthorized();
    }

    // --- OpenAPI -----------------------------------------------------------------------------

    public function test_openapi_documents_the_endpoints(): void
    {
        $this->app['env'] = 'local';

        $docs = $this->getJson('/docs/api.json')->assertOk();
        $resource = '#/components/schemas/AdminCategoryResource';

        $list = $docs->json('paths./v1/admin/categories.get');
        $this->assertNotNull($list, 'GET /v1/admin/categories is missing from the OpenAPI document');
        foreach (['200', '401', '403'] as $status) {
            $this->assertArrayHasKey($status, $list['responses'], "GET: response {$status} is not documented");
        }

        $create = $docs->json('paths./v1/admin/categories.post');
        $this->assertNotNull($create, 'POST /v1/admin/categories is missing from the OpenAPI document');
        foreach (['201', '401', '403', '422'] as $status) {
            $this->assertArrayHasKey($status, $create['responses'], "POST: response {$status} is not documented");
        }
        $this->assertSame('#/components/schemas/StoreCategoryRequest', $create['requestBody']['content']['application/json']['schema']['$ref']);
        $this->assertSame($resource, $create['responses']['201']['content']['application/json']['schema']['properties']['data']['$ref']);

        $update = $docs->json('paths./v1/admin/categories/{category}.patch');
        $this->assertNotNull($update, 'PATCH /v1/admin/categories/{category} is missing from the OpenAPI document');
        foreach (['200', '401', '403', '404', '422'] as $status) {
            $this->assertArrayHasKey($status, $update['responses'], "PATCH: response {$status} is not documented");
        }
        $this->assertSame('#/components/schemas/UpdateCategoryRequest', $update['requestBody']['content']['application/json']['schema']['$ref']);
        $this->assertSame($resource, $update['responses']['200']['content']['application/json']['schema']['properties']['data']['$ref']);

        $this->assertEqualsCanonicalizing(['name', 'slug', 'icon', 'is_active'], array_keys($docs->json('components.schemas.StoreCategoryRequest.properties')));
        $this->assertEqualsCanonicalizing(['name', 'slug', 'icon', 'is_active'], array_keys($docs->json('components.schemas.UpdateCategoryRequest.properties')));
        $this->assertSame(
            ['id', 'name', 'slug', 'icon', 'is_active', 'reports_count', 'created_at', 'updated_at'],
            $docs->json('components.schemas.AdminCategoryResource.required'),
        );
    }
}
