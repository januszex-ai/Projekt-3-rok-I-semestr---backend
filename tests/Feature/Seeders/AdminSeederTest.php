<?php

namespace Tests\Feature\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_active_admin_with_the_configured_password(): void
    {
        config(['menel.seed_admin' => ['email' => 'boss@menel.local', 'password' => 'S3cret-pass']]);

        $this->seed(AdminSeeder::class);

        $admin = User::query()->where('email', 'boss@menel.local')->firstOrFail();
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('S3cret-pass', $admin->password));
    }

    public function test_falls_back_to_default_password_on_local_and_testing(): void
    {
        config(['menel.seed_admin' => ['email' => 'admin@menel.local', 'password' => null]]);

        $this->seed(AdminSeeder::class);

        $this->assertTrue(Hash::check('password', User::query()->where('email', 'admin@menel.local')->value('password')));
    }

    public function test_is_idempotent_and_never_overwrites_an_existing_password(): void
    {
        $existing = User::factory()->inactive()->create(['email' => 'admin@menel.local', 'password' => 'kept-password']);
        config(['menel.seed_admin' => ['email' => 'admin@menel.local', 'password' => 'other']]);

        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $this->assertSame(1, User::query()->where('email', 'admin@menel.local')->count());
        $admin = $existing->fresh();
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('kept-password', $admin->password));
    }

    public function test_skips_outside_local_without_a_configured_password(): void
    {
        $this->app['env'] = 'production';
        config(['menel.seed_admin' => ['email' => 'admin@menel.local', 'password' => null]]);

        $this->seed(AdminSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'admin@menel.local']);
    }

    public function test_database_seeder_creates_the_admin(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', ['email' => config('menel.seed_admin.email'), 'role' => 'admin', 'is_active' => true]);
    }
}
