<?php

use App\Enums\JobOrderStatus;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\JobOrderLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

test('public tracker enforces rate limits and security headers with zero internal leakage', function (): void {
    RateLimiter::clear('public-tracker');

    $org = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $org->id]);
    $tech = User::factory()->forOrganization($org)->technician()->create([
        'email' => 'secret-tech-email@example.ph',
    ]);

    $jobOrder = JobOrder::factory()->create([
        'organization_id' => $org->id,
        'branch_id' => $branch->id,
        'tracking_code' => 'SEC92K',
        'status' => JobOrderStatus::Diagnosing,
    ]);

    JobOrderLog::create([
        'job_order_id' => $jobOrder->id,
        'user_id' => $tech->id,
        'from_status' => null,
        'to_status' => JobOrderStatus::Diagnosing,
        'public_note' => 'Unit received for inspection.',
        'internal_note' => 'TOP_SECRET_INTERNAL_DIAGNOSTIC_NOTE',
    ]);

    $response = $this->get(route('track.show', 'SEC92K'));

    $response->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
        ->assertHeader('Content-Security-Policy')
        ->assertSee('Unit received for inspection.')
        ->assertDontSee('TOP_SECRET_INTERNAL_DIAGNOSTIC_NOTE')
        ->assertDontSee('secret-tech-email@example.ph');

    $this->get(route('track.show', 'NOPE01'))->assertNotFound();

    for ($i = 0; $i < 18; $i++) {
        $this->get(route('track.show', 'SEC92K'))->assertOk();
    }

    // 21st request in the same minute is rate-limited (429)
    $this->get(route('track.show', 'SEC92K'))->assertTooManyRequests();
});

test('public estimate approval enforces 5 requests per minute rate limit', function (): void {
    $org = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $org->id]);
    $jobOrder = JobOrder::factory()->awaitingApproval(320000)->create([
        'organization_id' => $org->id,
        'branch_id' => $branch->id,
        'tracking_code' => 'RATE55',
    ]);

    $component = Livewire::test('pages::track.show', ['trackingCode' => $jobOrder->tracking_code]);

    for ($i = 0; $i < 5; $i++) {
        $component->call('approveEstimate')->assertOk();
    }

    $component->call('approveEstimate')->assertStatus(429);
});
