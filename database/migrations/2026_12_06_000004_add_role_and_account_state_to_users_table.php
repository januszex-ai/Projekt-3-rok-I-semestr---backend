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
            $table->enum('role', ['resident', 'officer', 'admin'])->default('resident')->after('email')->index();
            $table->boolean('is_active')->default(true)->after('role');
            $table->string('google_id')->nullable()->unique()->after('is_active');
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('users')->whereNull('password')->update(['password' => '']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable(false)->change();
            $table->dropUnique(['google_id']);
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'is_active', 'google_id']);
        });
    }
};
