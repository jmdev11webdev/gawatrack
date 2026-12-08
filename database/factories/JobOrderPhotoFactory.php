<?php

namespace Database\Factories;

use App\Enums\PhotoStage;
use App\Models\JobOrder;
use App\Models\JobOrderPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobOrderPhoto>
 */
class JobOrderPhotoFactory extends Factory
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
            'stage' => PhotoStage::Intake,
            'storage_path' => 'gawatrack/1/1/intake-photo.jpg',
            'caption' => 'Front housing condition upon intake.',
            'created_at' => now(),
        ];
    }
}
