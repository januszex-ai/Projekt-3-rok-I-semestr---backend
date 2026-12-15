<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{email: string, password: string|null} $config */
        $config = config('menel.seed_admin');
        $password = $config['password'] ?: null;

        if ($password === null && ! app()->environment(['local', 'testing'])) {
            $this->command?->warn('AdminSeeder skipped: set SEED_ADMIN_PASSWORD to create the admin account outside local/testing.');

            return;
        }

        $admin = User::query()->firstOrNew(['email' => $config['email']]);

        if (! $admin->exists) {
            $admin->name = 'Administrator';
            $admin->password = $password ?? 'password';
            $admin->email_verified_at = now();
        }

        $admin->role = UserRole::Admin;
        $admin->is_active = true;
        $admin->save();
    }
}
