<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Values hard-coded (not read from App\Enums\UserRole) so this migration never changes.
            $table->enum('role', ['resident', 'officer', 'admin'])->default('resident')->after('email')->index();
            $table->boolean('is_active')->default(true)->after('role');
            $table->string('google_id')->nullable()->unique()->after('is_active');
            // Accounts created through Google sign-in (B030) have no password.
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Password-less (Google) accounts get an unusable value so NOT NULL can be restored.
        DB::table('users')->whereNull('password')->update(['password' => '']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
            $table->dropUnique(['google_id']);
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'is_active', 'google_id']);
        });
    }
};
