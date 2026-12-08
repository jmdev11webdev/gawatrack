<?php

namespace Database\Factories;

use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $shopName = fake()->unique()->randomElement([
            'Kuya Jun Cellphone & Laptop Repair',
            'Mabuhay Appliance & Auto Works',
            'Bayanihan Gadget Clinic',
            'Taft Avenue Tech Hub',
            'Katipunan Micro-Solder Lab',
            'Cebu FixIt Electronics',
            'Davao Moto & Auto Diagnostic',
            'Makati Pro Device Care',
        ]).' '.fake()->unique()->numberBetween(10, 999);

        return [
            'name' => $shopName,
            'slug' => Str::slug($shopName),
            'contact_viber_or_phone' => '+63 917 '.fake()->numerify('### ####'),
            'plan_tier' => PlanTier::Solo499,
            'license_status' => SubscriptionStatus::Active,
            'trial_ends_at' => null,
        ];
    }

    public function trialing(): static
    {
        return $this->state(fn (array $attributes) => [
            'license_status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => now()->addDays(14),
        ]);
    }

    public function pastDue(): static
    {
        return $this->state(fn (array $attributes) => [
            'license_status' => SubscriptionStatus::PastDue,
            'trial_ends_at' => null,
        ]);
    }

    public function canceled(): static
    {
        return $this->state(fn (array $attributes) => [
            'license_status' => SubscriptionStatus::Canceled,
            'trial_ends_at' => null,
        ]);
    }

    public function shopTier(): static
    {
        return $this->state(fn (array $attributes) => [
            'plan_tier' => PlanTier::Shop1199,
        ]);
    }
}
