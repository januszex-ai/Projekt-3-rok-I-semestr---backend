<?php

namespace Tests\Feature\Console;

use App\Models\Report;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The command runs migrate:fresh, which cannot happen inside RefreshDatabase's wrapping transaction,
 * so this class uses DatabaseTruncation and leaves the migrated schema with empty tables behind.
 */
class ResetDemoDataTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        // DatabaseTruncation only truncates before each test; the command commits real rows, so clean up
        // after each test too, or the next RefreshDatabase test class would start with demo data.
        $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());
        Storage::fake('public');
        config(['menel.seed_demo.password' => null, 'menel.seed_admin' => ['email' => 'admin@menel.local', 'password' => null]]);
    }

    public function test_wipes_data_and_photos_and_seeds_the_demo(): void
    {
        $stranger = User::factory()->create(['email' => 'stranger@example.com']);
        Report::factory()->for($stranger, 'author')->create();
        Storage::disk('public')->put('reports/999/old.jpg', 'old');

        $this->artisan('menel:reset-demo', ['--force' => true])
            ->expectsOutputToContain('Demo data restored.')
            ->assertSuccessful();

        $this->assertDatabaseMissing('users', ['email' => 'stranger@example.com']);
        Storage::disk('public')->assertMissing('reports/999/old.jpg');
        $this->assertSame(40, Report::query()->count());
        $this->assertDatabaseHas('users', ['email' => 'admin@menel.local', 'role' => 'admin']);
        foreach ([...DemoSeeder::OFFICERS, ...DemoSeeder::RESIDENTS] as $account) {
            $this->assertDatabaseHas('users', ['email' => $account['email'], 'is_active' => true]);
        }
    }

    public function test_asks_for_confirmation_and_does_nothing_when_declined(): void
    {
        $user = User::factory()->create();
        Storage::disk('public')->put('reports/1/photo.jpg', 'photo');

        $this->artisan('menel:reset-demo')
            ->expectsConfirmation('This deletes ALL data in the "'.config('database.connections.mysql.database').'" database and all report photos. Continue?', 'no')
            ->assertFailed();

        $this->assertModelExists($user);
        Storage::disk('public')->assertExists('reports/1/photo.jpg');
        $this->assertSame(0, Report::query()->count());
    }

    public function test_refuses_to_run_outside_local_without_a_demo_password(): void
    {
        $user = User::factory()->create();
        $this->app['env'] = 'production';

        $this->artisan('menel:reset-demo', ['--force' => true])
            ->expectsOutputToContain('SEED_DEMO_PASSWORD')
            ->assertFailed();

        $this->assertModelExists($user);
    }
}
