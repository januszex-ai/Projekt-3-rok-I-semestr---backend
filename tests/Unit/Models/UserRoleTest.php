<?php

namespace Tests\Unit\Models;

use App\Enums\UserRole;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserRoleTest extends TestCase
{
    /**
     * @return array<string, array{UserRole, bool, bool}>
     */
    public static function roles(): array
    {
        return [
            'resident' => [UserRole::Resident, false, false],
            'officer' => [UserRole::Officer, true, false],
            'admin' => [UserRole::Admin, true, true],
        ];
    }

    #[DataProvider('roles')]
    public function test_is_staff_and_is_admin(UserRole $role, bool $isStaff, bool $isAdmin): void
    {
        $user = new User;
        $user->role = $role;

        $this->assertSame($isStaff, $user->isStaff());
        $this->assertSame($isStaff, $role->isStaff());
        $this->assertSame($isAdmin, $user->isAdmin());
    }

    public function test_new_user_defaults_to_active_resident(): void
    {
        $user = new User;

        $this->assertSame(UserRole::Resident, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertFalse($user->isStaff());
    }

    public function test_has_role_matches_any_of_the_given_roles(): void
    {
        $user = new User;
        $user->role = UserRole::Officer;

        $this->assertTrue($user->hasRole(UserRole::Officer, UserRole::Admin));
        $this->assertFalse($user->hasRole(UserRole::Admin));
        $this->assertFalse($user->hasRole());
    }

    public function test_role_and_is_active_are_not_mass_assignable(): void
    {
        $user = new User(['name' => 'X', 'role' => 'admin', 'is_active' => false]);

        $this->assertSame(UserRole::Resident, $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_google_id_is_hidden_from_serialization(): void
    {
        $user = new User;
        $user->forceFill(['name' => 'X', 'google_id' => '123']);

        $this->assertArrayNotHasKey('google_id', $user->toArray());
    }
}
