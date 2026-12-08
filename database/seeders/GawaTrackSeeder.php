<?php

namespace Database\Seeders;

use App\Enums\BillingMethod;
use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Enums\PhotoStage;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\JobOrderLog;
use App\Models\JobOrderPhoto;
use App\Models\Organization;
use App\Models\PaymentEvent;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Seeder;

class GawaTrackSeeder extends Seeder
{
    /**
     * Seed realistic Philippine repair shops, branches, staff, job orders, and billing records.
     */
    public function run(): void
    {
        $kuyaJun = Organization::create([
            'name' => 'Kuya Jun Cellphone & Laptop Repair',
            'slug' => 'kuya-jun-repair',
            'contact_viber_or_phone' => '+63 917 555 0142',
            'plan_tier' => PlanTier::Shop1199,
            'license_status' => SubscriptionStatus::Active,
            'trial_ends_at' => null,
        ]);

        Subscription::create([
            'organization_id' => $kuyaJun->id,
            'plan_tier' => PlanTier::Shop1199,
            'status' => SubscriptionStatus::Active,
            'payment_method' => BillingMethod::BpiAutoDebit,
            'paymongo_customer_id' => 'cust_kuyajun_001',
            'paymongo_mandate_id' => 'mand_bpi_kuyajun_001',
            'current_period_ends_at' => now()->addDays(24),
            'grace_period_ends_at' => null,
        ]);

        PaymentEvent::create([
            'organization_id' => $kuyaJun->id,
            'paymongo_event_id' => 'evt_kuyajun_202612_paid',
            'event_type' => 'payment.paid',
            'amount_cents' => PlanTier::Shop1199->amountCents(),
            'payload_json' => [
                'id' => 'evt_kuyajun_202612_paid',
                'type' => 'payment.paid',
                'currency' => 'PHP',
                'plan_tier' => PlanTier::Shop1199->value,
            ],
            'processed_at' => now()->subDays(6),
        ]);

        $cubaoBranch = Branch::create([
            'organization_id' => $kuyaJun->id,
            'name' => 'Cubao Farmers Plaza Branch',
            'address' => '2F Farmers Plaza, Araneta City, Cubao, Quezon City',
        ]);

        $espanaBranch = Branch::create([
            'organization_id' => $kuyaJun->id,
            'name' => 'España Main Workshop',
            'address' => '1428 España Blvd, Sampaloc, Manila',
        ]);

        $junOwner = User::factory()->forOrganization($kuyaJun)->owner()->create([
            'name' => 'Jun Del Rosario',
            'email' => 'jun@kuyajunrepair.ph',
        ]);

        $techMark = User::factory()->forOrganization($kuyaJun)->technician()->create([
            'name' => 'Mark Villanueva',
            'email' => 'mark@kuyajunrepair.ph',
        ]);

        $techRico = User::factory()->forOrganization($kuyaJun)->technician()->create([
            'name' => 'Rico Pascual',
            'email' => 'rico@kuyajunrepair.ph',
        ]);

        $iphoneJob = JobOrder::create([
            'organization_id' => $kuyaJun->id,
            'branch_id' => $cubaoBranch->id,
            'tracking_code' => 'KJ48MP',
            'customer_name' => 'Clarissa Bautista',
            'customer_contact' => '+63 917 882 3419',
            'item_category' => ItemCategory::Phone,
            'item_model' => 'iPhone 13 Pro Max',
            'serial_or_plate' => 'F2LZH9K2Q6R9',
            'reported_issue' => 'Green screen flicker after software update and weak battery.',
            'status' => JobOrderStatus::AwaitingApproval,
            'estimated_amount_cents' => 450000,
            'estimate_approved_at' => null,
            'warranty_days' => 30,
        ]);

        JobOrderLog::create([
            'job_order_id' => $iphoneJob->id,
            'user_id' => $junOwner->id,
            'from_status' => null,
            'to_status' => JobOrderStatus::Diagnosing,
            'public_note' => 'Received unit at Cubao Farmers Plaza counter.',
            'internal_note' => 'Battery health at 74%; OLED flex jumper check queued.',
            'created_at' => now()->subHours(5),
        ]);

        JobOrderLog::create([
            'job_order_id' => $iphoneJob->id,
            'user_id' => $techMark->id,
            'from_status' => JobOrderStatus::Diagnosing,
            'to_status' => JobOrderStatus::AwaitingApproval,
            'public_note' => 'Diagnosis complete: OLED flex bypass and genuine battery replacement quoted at ₱4,500.',
            'internal_note' => 'Verified display line continuity under microscope.',
            'created_at' => now()->subHours(2),
        ]);

        JobOrderPhoto::create([
            'job_order_id' => $iphoneJob->id,
            'stage' => PhotoStage::Intake,
            'storage_path' => "gawatrack/{$kuyaJun->id}/{$iphoneJob->id}/intake-front.jpg",
            'caption' => 'Intake photo showing green tint on display.',
            'created_at' => now()->subHours(5),
        ]);

        $laptopJob = JobOrder::create([
            'organization_id' => $kuyaJun->id,
            'branch_id' => $espanaBranch->id,
            'tracking_code' => 'KJ92TN',
            'customer_name' => 'Paolo Navarro',
            'customer_contact' => '+63 918 441 7720',
            'item_category' => ItemCategory::Laptop,
            'item_model' => 'MacBook Air M1 (A2337)',
            'serial_or_plate' => 'C02G849YQ6L4',
            'reported_issue' => 'USB-C ports not charging after brownout.',
            'status' => JobOrderStatus::ReadyPickup,
            'estimated_amount_cents' => 380000,
            'estimate_approved_at' => now()->subDays(1),
            'warranty_days' => 60,
        ]);

        JobOrderLog::create([
            'job_order_id' => $laptopJob->id,
            'user_id' => $techRico->id,
            'from_status' => JobOrderStatus::Testing,
            'to_status' => JobOrderStatus::ReadyPickup,
            'public_note' => 'CD3217 power IC replaced and 24-hour stress test passed. Ready for pickup.',
            'internal_note' => '20V negotiation stable at 3.25A on both Thunderbolt ports.',
            'created_at' => now()->subHours(3),
        ]);

        JobOrderPhoto::create([
            'job_order_id' => $laptopJob->id,
            'stage' => PhotoStage::Completed,
            'storage_path' => "gawatrack/{$kuyaJun->id}/{$laptopJob->id}/completed-board.jpg",
            'caption' => 'Completed logic board repair and USB-C meter test.',
            'created_at' => now()->subHours(3),
        ]);

        $mabuhay = Organization::create([
            'name' => 'Mabuhay Appliance & Auto Works',
            'slug' => 'mabuhay-appliance-auto',
            'contact_viber_or_phone' => '+63 927 310 9981',
            'plan_tier' => PlanTier::Solo499,
            'license_status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => now()->addDays(10),
        ]);

        Subscription::create([
            'organization_id' => $mabuhay->id,
            'plan_tier' => PlanTier::Solo499,
            'status' => SubscriptionStatus::Trialing,
            'payment_method' => BillingMethod::Qrph,
            'current_period_ends_at' => now()->addDays(10),
        ]);

        $mabuhayBranch = Branch::create([
            'organization_id' => $mabuhay->id,
            'name' => 'Pasig Kapasigan Main Shop',
            'address' => '45 Dr. Sixto Antonio Ave, Kapasigan, Pasig City',
        ]);

        $mabuhayOwner = User::factory()->forOrganization($mabuhay)->owner()->create([
            'name' => 'Danilo Magtanggol',
            'email' => 'danilo@mabuhayworks.ph',
        ]);

        $acJob = JobOrder::create([
            'organization_id' => $mabuhay->id,
            'branch_id' => $mabuhayBranch->id,
            'tracking_code' => 'MB74VX',
            'customer_name' => 'Teresita Aquino',
            'customer_contact' => '+63 995 612 0834',
            'item_category' => ItemCategory::Appliance,
            'item_model' => 'Carrier Aura Inverter PCB',
            'serial_or_plate' => 'CAR-INV-2024-881',
            'reported_issue' => 'E5 communication error between indoor and outdoor unit.',
            'status' => JobOrderStatus::Repairing,
            'estimated_amount_cents' => 280000,
            'estimate_approved_at' => now()->subHours(8),
            'warranty_days' => 30,
        ]);

        JobOrderLog::create([
            'job_order_id' => $acJob->id,
            'user_id' => $mabuhayOwner->id,
            'from_status' => JobOrderStatus::AwaitingApproval,
            'to_status' => JobOrderStatus::Repairing,
            'public_note' => 'Replacing damaged optocoupler and surge thermistor on inverter board.',
            'created_at' => now()->subHours(6),
        ]);

        JobOrder::create([
            'organization_id' => $mabuhay->id,
            'branch_id' => $mabuhayBranch->id,
            'tracking_code' => 'MB39WK',
            'customer_name' => 'Ramon Mercado',
            'customer_contact' => '+63 916 704 2215',
            'item_category' => ItemCategory::Vehicle,
            'item_model' => 'Toyota Vios 1.3 E 2021',
            'serial_or_plate' => 'NDK 4821',
            'reported_issue' => 'Alternator not charging battery when A/C is on.',
            'status' => JobOrderStatus::Diagnosing,
            'estimated_amount_cents' => null,
            'warranty_days' => 15,
        ]);
    }
}
