<?php

use App\Enums\PlanTier;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('solo_499 and shop_1199 enforce branch and technician plan limits', function (): void {
    $soloOrg = Organization::factory()->create(['plan_tier' => PlanTier::Solo499]);
    $soloOwner = User::factory()->forOrganization($soloOrg)->owner()->create();

    expect($soloOrg->canAddBranch())->toBeTrue()
        ->and(Gate::forUser($soloOwner)->allows('create', Branch::class))->toBeTrue();

    Branch::factory()->create(['organization_id' => $soloOrg->id]);

    expect($soloOrg->canAddBranch())->toBeFalse()
        ->and(Gate::forUser($soloOwner)->allows('create', Branch::class))->toBeFalse();

    expect($soloOrg->canAddTechnician())->toBeTrue();
    User::factory()->forOrganization($soloOrg)->technician()->create();
    expect($soloOrg->canAddTechnician())->toBeFalse();

    $shopOrg = Organization::factory()->shopTier()->create();
    $shopOwner = User::factory()->forOrganization($shopOrg)->owner()->create();

    Branch::factory()->count(2)->create(['organization_id' => $shopOrg->id]);
    expect($shopOrg->canAddBranch())->toBeTrue()
        ->and(Gate::forUser($shopOwner)->allows('create', Branch::class))->toBeTrue();

    Branch::factory()->create(['organization_id' => $shopOrg->id]);
    expect($shopOrg->canAddBranch())->toBeFalse()
        ->and(Gate::forUser($shopOwner)->allows('create', Branch::class))->toBeFalse();

    User::factory()->forOrganization($shopOrg)->technician()->count(5)->create();
    expect($shopOrg->canAddTechnician())->toBeTrue();
    User::factory()->forOrganization($shopOrg)->technician()->create();
    expect($shopOrg->canAddTechnician())->toBeFalse();
});

test('subscription middleware allows read-only and billing routes when past due or canceled but blocks writes', function (): void {
    Route::middleware(['web', 'auth', 'subscription.active'])->group(function (): void {
        Route::get('/_test/job-orders', fn () => response()->json(['ok' => true]));
        Route::post('/_test/job-orders', fn () => response()->json(['created' => true], 201));
        Route::post('/billing/subscribe', fn () => response()->json(['billing' => true]));
    });

    $pastDueOrg = Organization::factory()->pastDue()->create();
    $pastDueOwner = User::factory()->forOrganization($pastDueOrg)->owner()->create();

    $this->actingAs($pastDueOwner)
        ->get('/_test/job-orders')
        ->assertOk();

    $this->actingAs($pastDueOwner)
        ->post('/billing/subscribe')
        ->assertOk();

    $this->actingAs($pastDueOwner)
        ->post('/_test/job-orders')
        ->assertForbidden();

    $canceledOrg = Organization::factory()->canceled()->create();
    $canceledOwner = User::factory()->forOrganization($canceledOrg)->owner()->create();

    $this->actingAs($canceledOwner)
        ->post('/_test/job-orders')
        ->assertForbidden();

    $activeOrg = Organization::factory()->create();
    $activeOwner = User::factory()->forOrganization($activeOrg)->owner()->create();

    $this->actingAs($activeOwner)
        ->post('/_test/job-orders')
        ->assertCreated();
});
