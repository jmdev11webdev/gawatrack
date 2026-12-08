<?php

use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;
use App\Models\PaymentEvent;
use App\Models\Scopes\OrganizationScope;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('organization global scope isolates tenant queries while permitting explicit tracking lookups', function (): void {
    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();

    $ownerA = User::factory()->forOrganization($orgA)->owner()->create();
    $ownerB = User::factory()->forOrganization($orgB)->owner()->create();

    $branchA = Branch::factory()->create(['organization_id' => $orgA->id]);
    $branchB = Branch::factory()->create(['organization_id' => $orgB->id]);

    $jobOrderA = JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
        'tracking_code' => 'TRKA23',
    ]);
    $jobOrderB = JobOrder::factory()->create([
        'organization_id' => $orgB->id,
        'branch_id' => $branchB->id,
        'tracking_code' => 'TRKB45',
    ]);

    Subscription::factory()->create(['organization_id' => $orgA->id]);
    Subscription::factory()->create(['organization_id' => $orgB->id]);

    PaymentEvent::factory()->create(['organization_id' => $orgA->id]);
    PaymentEvent::factory()->create(['organization_id' => $orgB->id]);

    $this->actingAs($ownerA);

    expect(JobOrder::query()->pluck('id')->all())->toBe([$jobOrderA->id])
        ->and(Branch::query()->pluck('id')->all())->toBe([$branchA->id])
        ->and(Subscription::query()->pluck('organization_id')->all())->toBe([$orgA->id])
        ->and(PaymentEvent::query()->pluck('organization_id')->all())->toBe([$orgA->id])
        ->and(JobOrder::findByTrackingCode('trkb45')?->id)->toBe($jobOrderB->id);

    $this->actingAs($ownerB);

    expect(JobOrder::query()->pluck('id')->all())->toBe([$jobOrderB->id])
        ->and(JobOrder::withoutGlobalScope(OrganizationScope::class)->count())->toBe(2);
});

test('policies and scoped route bindings block cross-organization access with 403 or 404', function (): void {
    Route::middleware(['web', 'auth'])->group(function (): void {
        Route::get('/_test/orders/{jobOrder}', function (JobOrder $jobOrder) {
            Gate::authorize('view', $jobOrder);

            return response()->json(['id' => $jobOrder->id]);
        });
        Route::delete('/_test/branches/{branch}', function (Branch $branch) {
            Gate::authorize('delete', $branch);

            return response()->noContent();
        });
    });

    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();

    $ownerA = User::factory()->forOrganization($orgA)->owner()->create();
    $techA = User::factory()->forOrganization($orgA)->technician()->create();
    $ownerB = User::factory()->forOrganization($orgB)->owner()->create();

    $branchA = Branch::factory()->create(['organization_id' => $orgA->id]);
    $jobOrderA = JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
    ]);

    expect(Gate::forUser($ownerA)->allows('view', $jobOrderA))->toBeTrue()
        ->and(Gate::forUser($ownerA)->allows('delete', $jobOrderA))->toBeTrue()
        ->and(Gate::forUser($techA)->allows('update', $jobOrderA))->toBeTrue()
        ->and(Gate::forUser($techA)->allows('delete', $jobOrderA))->toBeFalse()
        ->and(Gate::forUser($techA)->allows('delete', $branchA))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('view', $jobOrderA))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('update', $jobOrderA))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('delete', $jobOrderA))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('view', $branchA))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('update', $branchA))->toBeFalse()
        ->and(Gate::forUser($ownerB)->allows('delete', $branchA))->toBeFalse();

    $this->actingAs($ownerB)
        ->get("/_test/orders/{$jobOrderA->id}")
        ->assertNotFound();

    $this->actingAs($techA)
        ->delete("/_test/branches/{$branchA->id}")
        ->assertForbidden();
});
