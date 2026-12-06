<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_check_reports_api_and_database_ok(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertExactJson([
                'status' => 'ok',
                'database' => 'ok',
            ]);
    }

    public function test_health_check_returns_503_when_database_is_unreachable(): void
    {
        $connection = config('database.default');

        // Point the default connection at a closed port so connecting fails immediately.
        config([
            "database.connections.{$connection}.host" => '127.0.0.1',
            "database.connections.{$connection}.port" => 1,
        ]);
        DB::purge($connection);

        $this->getJson('/api/v1/health')
            ->assertServiceUnavailable()
            ->assertExactJson([
                'status' => 'error',
                'database' => 'unavailable',
            ]);
    }

    public function test_legacy_unversioned_health_route_is_gone(): void
    {
        $this->getJson('/api/health')->assertNotFound();
    }

    public function test_cors_headers_are_sent_for_frontend_origin(): void
    {
        $origin = config('cors.allowed_origins')[0];

        $this->getJson('/api/v1/health', ['Origin' => $origin])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', $origin);
    }
}
