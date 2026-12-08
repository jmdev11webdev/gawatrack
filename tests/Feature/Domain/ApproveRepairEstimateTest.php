<?php

use App\Actions\ApproveRepairEstimateAction;
use App\Enums\JobOrderStatus;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;

test('customer can approve a repair estimate idempotently', function (): void {
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);
    $jobOrder = JobOrder::factory()->awaitingApproval(350000)->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
    ]);

    $action = app(ApproveRepairEstimateAction::class);

    $approved = $action->handle($jobOrder, 'Approved via public tracking page.');

    expect($approved->status)->toBe(JobOrderStatus::Repairing)
        ->and($approved->estimate_approved_at)->not->toBeNull()
        ->and($approved->logs()->count())->toBe(1)
        ->and($approved->logs->first()->from_status)->toBe(JobOrderStatus::AwaitingApproval)
        ->and($approved->logs->first()->to_status)->toBe(JobOrderStatus::Repairing);

    $firstApprovedAt = $approved->estimate_approved_at;

    $secondCall = $action->handle($approved, 'Duplicate click.');

    expect($secondCall->estimate_approved_at?->equalTo($firstApprovedAt))->toBeTrue()
        ->and($secondCall->status)->toBe(JobOrderStatus::Repairing)
        ->and($secondCall->logs()->count())->toBe(1);
});

test('estimate approval fails when status is not awaiting approval or amount is missing', function (): void {
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);

    $diagnosingOrder = JobOrder::factory()->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
        'status' => JobOrderStatus::Diagnosing,
        'estimated_amount_cents' => 250000,
    ]);

    expect(fn () => app(ApproveRepairEstimateAction::class)->handle($diagnosingOrder))
        ->toThrow(DomainException::class);

    $missingAmountOrder = JobOrder::factory()->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
        'status' => JobOrderStatus::AwaitingApproval,
        'estimated_amount_cents' => null,
    ]);

    expect(fn () => app(ApproveRepairEstimateAction::class)->handle($missingAmountOrder))
        ->toThrow(DomainException::class);
});
