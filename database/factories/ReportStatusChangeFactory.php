<?php

namespace Database\Factories;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\ReportStatusChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportStatusChange>
 */
class ReportStatusChangeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory(),
            'old_status' => ReportStatus::Submitted,
            'new_status' => ReportStatus::Accepted,
            'actor_id' => User::factory(),
            'reason' => null,
        ];
    }
}
