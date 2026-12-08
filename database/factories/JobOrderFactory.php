<?php

namespace Database\Factories;

use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobOrder>
 */
class JobOrderFactory extends Factory
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $item = fake()->randomElement([
            ['category' => ItemCategory::Phone, 'model' => 'iPhone 14 Pro', 'issue' => 'No display after drop, charging port loose.'],
            ['category' => ItemCategory::Laptop, 'model' => 'Lenovo ThinkPad T14 Gen 3', 'issue' => 'Overheating under load and fan rattling.'],
            ['category' => ItemCategory::Appliance, 'model' => 'Panasonic Inverter Split-Type AC 1.5HP', 'issue' => 'Blinking timer LED, compressor not engaging.'],
            ['category' => ItemCategory::Vehicle, 'model' => 'Honda Click 125i', 'issue' => 'Hard starting in the morning, throttle hesitation.'],
        ]);

        return [
            'organization_id' => Organization::factory(),
            'branch_id' => fn (array $attributes) => Branch::factory()->create([
                'organization_id' => $attributes['organization_id'],
            ])->id,
            'tracking_code' => $this->randomCode(),
            'customer_name' => fake()->randomElement(['Carlo Mendoza', 'Marisol Reyes', 'Jerome Bautista', 'Angelica Santos']),
            'customer_contact' => '+63 917 '.fake()->numerify('### ####'),
            'item_category' => $item['category'],
            'item_model' => $item['model'],
            'serial_or_plate' => strtoupper(fake()->bothify('SN-####-????')),
            'reported_issue' => $item['issue'],
            'status' => JobOrderStatus::Diagnosing,
            'estimated_amount_cents' => null,
            'estimate_approved_at' => null,
            'warranty_days' => 30,
            'claimed_at' => null,
        ];
    }

    public function awaitingApproval(int $amountCents = 250000): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => JobOrderStatus::AwaitingApproval,
            'estimated_amount_cents' => $amountCents,
            'estimate_approved_at' => null,
        ]);
    }

    private function randomCode(): string
    {
        $code = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < 6; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }
}
