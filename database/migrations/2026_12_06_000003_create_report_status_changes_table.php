<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $statuses = ['submitted', 'accepted', 'assigned', 'in_progress', 'resolved', 'rejected'];

        // Append-only history of status changes (no updated_at).
        Schema::create('report_status_changes', function (Blueprint $table) use ($statuses) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->enum('old_status', $statuses)->nullable();
            $table->enum('new_status', $statuses);
            $table->foreignId('actor_id')->constrained('users');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_status_changes');
    }
};
