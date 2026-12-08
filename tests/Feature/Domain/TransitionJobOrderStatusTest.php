<?php

use App\Actions\TransitionJobOrderStatusAction;
use App\Enums\JobOrderStatus;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

test('job order follows valid transitions and stamps claimed_at when claimed', function (): void {
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);
    $technician = User::factory()->forOrganization($organization)->technician()->create();
    $jobOrder = JobOrder::factory()->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
        'status' => JobOrderStatus::Diagnosing,
    ]);

    $action = app(TransitionJobOrderStatusAction::class);

    $jobOrder = $action->handle($jobOrder, JobOrderStatus::Repairing, $technician, 'Started board repair.', 'Replaced shorted capacitor.');
    expect($jobOrder->status)->toBe(JobOrderStatus::Repairing)
        ->and($jobOrder->claimed_at)->toBeNull();

    $jobOrder = $action->handle($jobOrder, JobOrderStatus::Testing, $technician, 'Running 2-hour diagnostics.');
    $jobOrder = $action->handle($jobOrder, JobOrderStatus::ReadyPickup, $technician, 'Ready for pickup.');
    $jobOrder = $action->handle($jobOrder, JobOrderStatus::Claimed, $technician, 'Claimed by customer.');

    expect($jobOrder->status)->toBe(JobOrderStatus::Claimed)
        ->and($jobOrder->claimed_at)->not->toBeNull()
        ->and($jobOrder->logs()->count())->toBe(4);
});

test('invalid status transition throws domain exception and does not write log', function (): void {
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);
    $owner = User::factory()->forOrganization($organization)->owner()->create();
    $jobOrder = JobOrder::factory()->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
        'status' => JobOrderStatus::Diagnosing,
    ]);

    expect(fn () => app(TransitionJobOrderStatusAction::class)->handle(
        $jobOrder,
        JobOrderStatus::Claimed,
        $owner,
    ))->toThrow(DomainException::class);

    $jobOrder->refresh();

    expect($jobOrder->status)->toBe(JobOrderStatus::Diagnosing)
        ->and($jobOrder->claimed_at)->toBeNull()
        ->and($jobOrder->logs()->count())->toBe(0);
});

test('user from another organization cannot transition a job order', function (): void {
    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();

    $branchA = Branch::factory()->create(['organization_id' => $orgA->id]);
    $jobOrderA = JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
        'status' => JobOrderStatus::Diagnosing,
    ]);

    $outsider = User::factory()->forOrganization($orgB)->owner()->create();

    expect(fn () => app(TransitionJobOrderStatusAction::class)->handle(
        $jobOrderA,
        JobOrderStatus::Repairing,
        $outsider,
    ))->toThrow(AuthorizationException::class);
});
