<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $branch = fake()->randomElement([
            ['name' => 'Cubao Araneta Branch', 'address' => '2F Farmers Plaza, Araneta City, Quezon City'],
            ['name' => 'Greenhills Theater Mall', 'address' => '3F V-Mall Annex, Ortigas Ave, San Juan City'],
            ['name' => 'España Main Shop', 'address' => '1428 España Blvd, Sampaloc, Manila'],
            ['name' => 'Makati Chino Roces', 'address' => 'Unit 104 Pasong Tamo Bldg, Chino Roces Ave, Makati'],
            ['name' => 'Alabang Starmall Stall', 'address' => 'GF Cyberzone Wing, Alabang, Muntinlupa'],
        ]);

        return [
            'organization_id' => Organization::factory(),
            'name' => $branch['name'],
            'address' => $branch['address'],
        ];
    }
}
