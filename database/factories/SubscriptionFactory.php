<?php

namespace Database\Factories;

use App\Enums\BillingMethod;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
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
            'plan_tier' => PlanTier::Solo499,
            'status' => SubscriptionStatus::Active,
            'payment_method' => BillingMethod::Qrph,
            'paymongo_customer_id' => 'cust_'.fake()->bothify('????????????'),
            'paymongo_mandate_id' => null,
            'current_period_ends_at' => now()->addMonth(),
            'grace_period_ends_at' => null,
        ];
    }
}
