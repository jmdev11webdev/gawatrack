<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(GawaTrackSeeder::class);

        $firstOrganization = Organization::query()->first();

        User::factory()->create([
            'organization_id' => $firstOrganization?->id,
            'role' => UserRole::Owner,
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
