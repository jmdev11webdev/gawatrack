<?php

use App\Actions\CreateJobOrderAction;
use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

test('owner can create a job order with an unambiguous tracking code and initial log', function (): void {
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);
    $owner = User::factory()->forOrganization($organization)->owner()->create();

    $jobOrder = app(CreateJobOrderAction::class)->handle($owner, $branch, [
        'customer_name' => 'Juan Dela Cruz',
        'customer_contact' => '+63 917 123 4567',
        'item_category' => ItemCategory::Phone->value,
        'item_model' => 'Samsung Galaxy S23',
        'serial_or_plate' => 'R58W123456A',
        'reported_issue' => 'Cracked OLED screen and unresponsive touch.',
        'estimated_amount_cents' => 650000,
        'warranty_days' => 30,
        'public_note' => 'Checked in at Cubao branch.',
        'internal_note' => 'Frame slightly dented on top-left corner.',
    ]);

    expect($jobOrder->organization_id)->toBe($organization->id)
        ->and($jobOrder->branch_id)->toBe($branch->id)
        ->and($jobOrder->status)->toBe(JobOrderStatus::Diagnosing)
        ->and($jobOrder->tracking_code)->toMatch('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/')
        ->and($jobOrder->tracking_code)->not->toMatch('/[0O1IL]/')
        ->and($jobOrder->logs)->toHaveCount(1)
        ->and($jobOrder->logs->first()->from_status)->toBeNull()
        ->and($jobOrder->logs->first()->to_status)->toBe(JobOrderStatus::Diagnosing)
        ->and($jobOrder->logs->first()->user_id)->toBe($owner->id);
});

test('generated tracking codes are unique across multiple job orders', function (): void {
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);
    $owner = User::factory()->forOrganization($organization)->owner()->create();
    $action = app(CreateJobOrderAction::class);

    $codes = [];

    for ($i = 0; $i < 25; $i++) {
        $jobOrder = $action->handle($owner, $branch, [
            'customer_name' => "Customer {$i}",
            'customer_contact' => '+63 917 000 0000',
            'item_category' => ItemCategory::Laptop->value,
            'item_model' => 'Acer Nitro 5',
            'reported_issue' => 'No power.',
        ]);

        $codes[] = $jobOrder->tracking_code;
    }

    expect(array_unique($codes))->toHaveCount(25)
        ->and(JobOrder::query()->count())->toBe(25);
});

test('creating a job order fails when subscription is past due or expired trial', function (): void {
    $pastDueOrg = Organization::factory()->pastDue()->create();
    $pastDueBranch = Branch::factory()->create(['organization_id' => $pastDueOrg->id]);
    $pastDueOwner = User::factory()->forOrganization($pastDueOrg)->owner()->create();

    expect(fn () => app(CreateJobOrderAction::class)->handle($pastDueOwner, $pastDueBranch, [
        'customer_name' => 'Maria Santos',
        'customer_contact' => '+63 917 999 8888',
        'item_category' => ItemCategory::Phone->value,
        'item_model' => 'iPhone 12',
        'reported_issue' => 'Battery drain.',
    ]))->toThrow(AuthorizationException::class);

    $expiredTrialOrg = Organization::factory()->trialing()->create([
        'trial_ends_at' => now()->subDay(),
    ]);
    $expiredBranch = Branch::factory()->create(['organization_id' => $expiredTrialOrg->id]);
    $expiredOwner = User::factory()->forOrganization($expiredTrialOrg)->owner()->create();

    expect(fn () => app(CreateJobOrderAction::class)->handle($expiredOwner, $expiredBranch, [
        'customer_name' => 'Maria Santos',
        'customer_contact' => '+63 917 999 8888',
        'item_category' => ItemCategory::Phone->value,
        'item_model' => 'iPhone 12',
        'reported_issue' => 'Battery drain.',
    ]))->toThrow(AuthorizationException::class);
});

test('creating a job order fails when branch belongs to another organization', function (): void {
    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();

    $ownerA = User::factory()->forOrganization($orgA)->owner()->create();
    $branchB = Branch::factory()->create(['organization_id' => $orgB->id]);

    expect(fn () => app(CreateJobOrderAction::class)->handle($ownerA, $branchB, [
        'customer_name' => 'Pedro Reyes',
        'customer_contact' => '+63 917 555 1234',
        'item_category' => ItemCategory::Vehicle->value,
        'item_model' => 'Yamaha NMAX',
        'reported_issue' => 'Brake noise.',
    ]))->toThrow(AuthorizationException::class);
});
