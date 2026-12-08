<?php

namespace Database\Factories;

use App\Enums\JobOrderStatus;
use App\Models\JobOrder;
use App\Models\JobOrderLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobOrderLog>
 */
class JobOrderLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_order_id' => JobOrder::factory(),
            'user_id' => User::factory(),
            'from_status' => null,
            'to_status' => JobOrderStatus::Diagnosing,
            'public_note' => 'Unit checked in at front desk for initial diagnostics.',
            'internal_note' => 'Checked physical housing and verified serial number.',
            'created_at' => now(),
        ];
    }
}
