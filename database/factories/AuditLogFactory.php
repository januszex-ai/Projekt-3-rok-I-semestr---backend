<?php

namespace Database\Factories;

use App\Enums\AuditAction;
use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory()->officer(),
            'action' => AuditAction::ReportStatusChanged,
            'subject_type' => 'report',
            'subject_id' => Report::factory(),
            'old_values' => ['status' => ReportStatus::Submitted->value],
            'new_values' => ['status' => ReportStatus::Accepted->value],
            'ip' => fake()->ipv4(),
        ];
    }
}
