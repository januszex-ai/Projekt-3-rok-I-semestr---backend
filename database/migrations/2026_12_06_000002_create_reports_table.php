<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users');
            $table->foreignId('category_id')->constrained();
            $table->string('description', 1000);
            // NOT NULL is required for a SPATIAL INDEX in MySQL; SRID 4326 = WGS 84 (lat/lng).
            $table->geometry('location', subtype: 'point', srid: 4326);
            // Values hard-coded (not read from App\Enums\ReportStatus) so this migration never changes.
            $table->enum('status', ['submitted', 'accepted', 'assigned', 'in_progress', 'resolved', 'rejected'])
                ->default('submitted')
                ->index();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->spatialIndex('location');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
