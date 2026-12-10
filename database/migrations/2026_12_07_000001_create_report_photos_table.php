<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            // Relative path on the `public` disk, e.g. reports/12/<uuid>.jpg.
            $table->string('path');
            // Values hard-coded (not read from App\Enums\PhotoType) so this migration never changes.
            $table->enum('type', ['report', 'after_fix']);
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();

            $table->index(['report_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_photos');
    }
};
