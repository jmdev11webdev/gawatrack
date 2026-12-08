<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\PaymentEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentEvent>
 */
class PaymentEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'paymongo_event_id' => 'evt_'.fake()->unique()->bothify('????????????????'),
            'event_type' => 'payment.paid',
            'amount_cents' => 119900,
            'payload_json' => [
                'type' => 'payment.paid',
                'currency' => 'PHP',
            ],
            'processed_at' => now(),
        ];
    }
}
