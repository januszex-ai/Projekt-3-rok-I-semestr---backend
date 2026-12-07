<?php

namespace Database\Factories;

use App\Models\Report;
use App\Models\ReportComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportComment>
 */
class ReportCommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory(),
            'author_id' => User::factory()->officer(),
            'body' => fake()->sentence(12),
        ];
    }
}
