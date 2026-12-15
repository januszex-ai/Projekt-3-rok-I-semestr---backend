<?php

namespace Tests\Feature\Models;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_table_has_role_and_account_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['role', 'is_active', 'google_id']));
    }

    public function test_database_defaults_to_active_resident(): void
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Raw', 'email' => 'raw@example.com', 'password' => 'x',
        ]);

        $user = User::query()->findOrFail($id);
        $this->assertSame(UserRole::Resident, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertNull($user->google_id);
    }

    public function test_google_account_can_have_no_password(): void
    {
        $user = User::factory()->google()->create();

        $this->assertNull($user->fresh()->password);
        $this->assertNotNull($user->google_id);
    }

    public function test_google_id_is_unique(): void
    {
        User::factory()->create(['google_id' => '1234567890']);

        $this->expectException(UniqueConstraintViolationException::class);
        User::factory()->create(['google_id' => '1234567890']);
    }

    public function test_role_is_restricted_to_the_three_values(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert(['name' => 'X', 'email' => 'x@example.com', 'password' => 'x', 'role' => 'contractor']);
    }

    public function test_factory_states(): void
    {
        $this->assertSame(UserRole::Officer, User::factory()->officer()->create()->role);
        $this->assertSame(UserRole::Admin, User::factory()->admin()->create()->role);
        $this->assertFalse(User::factory()->inactive()->create()->is_active);
    }
}
