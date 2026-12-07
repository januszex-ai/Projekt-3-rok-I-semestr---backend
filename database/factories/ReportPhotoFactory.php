<?php

namespace Database\Factories;

use App\Enums\PhotoType;
use App\Models\Report;
use App\Models\ReportPhoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates only the database row; the file itself is not written to the disk.
 *
 * @extends Factory<ReportPhoto>
 */
class ReportPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory(),
            'path' => fn (array $attributes): string => 'reports/'.$attributes['report_id'].'/'.fake()->uuid().'.jpg',
            'type' => PhotoType::Report,
            'uploaded_by' => User::factory(),
        ];
    }

    public function afterFix(): static
    {
        return $this->state(fn (): array => ['type' => PhotoType::AfterFix]);
    }
}
