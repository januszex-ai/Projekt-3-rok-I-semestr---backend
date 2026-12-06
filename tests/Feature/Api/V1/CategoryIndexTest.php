<?php

namespace Tests\Feature\Api\V1;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_active_categories_sorted_by_name(): void
    {
        $roads = Category::factory()->create(['name' => 'Uszkodzenia nawierzchni', 'slug' => 'road-damage', 'icon' => 'construction']);
        $light = Category::factory()->create(['name' => 'Oświetlenie uliczne', 'slug' => 'street-lighting', 'icon' => 'lightbulb']);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ['id' => $light->id, 'name' => 'Oświetlenie uliczne', 'slug' => 'street-lighting', 'icon' => 'lightbulb'],
                    ['id' => $roads->id, 'name' => 'Uszkodzenia nawierzchni', 'slug' => 'road-damage', 'icon' => 'construction'],
                ],
            ]);
    }

    public function test_inactive_categories_are_not_returned(): void
    {
        $active = Category::factory()->create();
        $inactive = Category::factory()->inactive()->create();

        $response = $this->getJson('/api/v1/categories')->assertOk();

        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $active->id);
        $this->assertNotContains($inactive->id, array_column($response->json('data'), 'id'));
    }

    public function test_returns_empty_list_when_there_are_no_active_categories(): void
    {
        Category::factory()->inactive()->create();

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertExactJson(['data' => []]);
    }

    public function test_hidden_data_is_never_returned(): void
    {
        $author = User::factory()->create(['name' => 'Anna Tajna', 'email' => 'anna.tajna@example.com']);
        $category = Category::factory()->create();
        Report::factory()->for($author, 'author')->for($category)->withStatus(ReportStatus::Rejected)->create([
            'description' => 'Rejected report that must stay hidden',
        ]);
        Report::factory()->for($author, 'author')->for($category)->create();

        $response = $this->getJson('/api/v1/categories')->assertOk();

        // Only the public category fields: no reports, counts, authors, flags or timestamps.
        $this->assertSame(['id', 'name', 'slug', 'icon'], array_keys($response->json('data.0')));

        $body = $response->getContent();
        $this->assertStringNotContainsString('anna.tajna@example.com', $body);
        $this->assertStringNotContainsString('Anna Tajna', $body);
        $this->assertStringNotContainsString('Rejected report that must stay hidden', $body);
        $this->assertStringNotContainsString(ReportStatus::Rejected->value, $body);
    }

    public function test_authenticated_user_gets_the_same_list(): void
    {
        Category::factory()->count(2)->create();

        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_unknown_query_parameters_are_ignored(): void
    {
        // The endpoint accepts no input, so there is nothing to reject with 422.
        Category::factory()->create();
        Category::factory()->inactive()->create();

        $this->getJson('/api/v1/categories?include_inactive=1&page=abc&per_page=-1')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_endpoint_is_documented_in_openapi(): void
    {
        $this->app['env'] = 'local';

        $response = $this->getJson('/docs/api.json')->assertOk();

        $operation = $response->json('paths./v1/categories.get');
        $this->assertNotNull($operation, 'GET /v1/categories is missing from the OpenAPI document');
        $this->assertSame([], $operation['security']);
        $this->assertSame(
            ['id', 'name', 'slug', 'icon'],
            $response->json('components.schemas.CategoryResource.required'),
        );
    }
}
