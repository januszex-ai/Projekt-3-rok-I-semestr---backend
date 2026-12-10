<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiDocumentationTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function publicEnvironments(): array
    {
        return ['local' => ['local'], 'staging' => ['staging']];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function restrictedEnvironments(): array
    {
        return ['production' => ['production'], 'testing' => ['testing']];
    }

    #[DataProvider('publicEnvironments')]
    public function test_docs_ui_is_available_on_local_and_staging(string $environment): void
    {
        $this->app['env'] = $environment;

        $this->get('/docs/api')
            ->assertOk()
            ->assertSee('MENEL API');
    }

    #[DataProvider('publicEnvironments')]
    public function test_openapi_json_is_available_on_local_and_staging(string $environment): void
    {
        $this->app['env'] = $environment;

        $this->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('info.title', 'MENEL API')
            ->assertJsonStructure(['openapi', 'info', 'servers', 'paths', 'components']);
    }

    #[DataProvider('restrictedEnvironments')]
    public function test_docs_are_forbidden_in_other_environments(string $environment): void
    {
        $this->app['env'] = $environment;

        $this->get('/docs/api')->assertForbidden();
        $this->getJson('/docs/api.json')->assertForbidden();
    }

    public function test_openapi_json_lists_the_health_endpoint_as_public(): void
    {
        $this->app['env'] = 'local';

        $this->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('paths./v1/health.get.operationId', 'v1.health')
            ->assertJsonPath('paths./v1/health.get.security', [])
            ->assertJsonStructure(['paths' => ['/v1/health' => ['get' => ['responses' => ['200', '503']]]]]);
    }

    public function test_openapi_json_documents_sanctum_cookie_auth(): void
    {
        $this->app['env'] = 'local';

        $response = $this->getJson('/docs/api.json')
            ->assertOk()
            ->assertJsonPath('components.securitySchemes.sanctumCookie.type', 'apiKey')
            ->assertJsonPath('components.securitySchemes.sanctumCookie.in', 'cookie')
            ->assertJsonPath('components.securitySchemes.sanctumCookie.name', config('session.cookie'))
            ->assertJsonPath('security', [['sanctumCookie' => []]]);

        // Routes behind auth:sanctum inherit the global cookie requirement (no public override).
        $this->assertArrayNotHasKey('security', $response->json('paths./v1/auth/me.get'));
    }
}
