<?php

namespace Database\Factories;

use App\Enums\ReportStatus;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use App\ValueObjects\Point;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        /** @var array{min_lat: float, max_lat: float, min_lng: float, max_lng: float} $bbox */
        $bbox = config('menel.bbox');

        return [
            'author_id' => User::factory(),
            'category_id' => Category::factory(),
            'description' => fake()->text(500), // not realText(): it builds a large Markov index per Faker instance
            'location' => new Point(
                fake()->randomFloat(7, $bbox['min_lat'], $bbox['max_lat']),
                fake()->randomFloat(7, $bbox['min_lng'], $bbox['max_lng']),
            ),
            'status' => ReportStatus::Submitted,
        ];
    }

    public function at(float $lat, float $lng): static
    {
        return $this->state(fn (array $attributes) => ['location' => new Point($lat, $lng)]);
    }

    public function withStatus(ReportStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'resolved_at' => $status === ReportStatus::Resolved ? now() : null,
            'rejection_reason' => $status === ReportStatus::Rejected ? fake()->sentence() : null,
        ]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReportStatus::Assigned,
            'assigned_to_id' => $user->id,
        ]);
    }
}
