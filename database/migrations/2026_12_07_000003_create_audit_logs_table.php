<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only: rows are never updated or deleted, so there is no updated_at.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // Null for actions without a signed-in user (console, queue) or after the user was deleted.
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // App\Enums\AuditAction value, e.g. "report.status_changed".
            $table->string('action', 64)->index();
            // Morph alias ("report", "user", "category") + id; indexed together for per-record history.
            $table->morphs('subject');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            // IPv4 or IPv6 of the request.
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
