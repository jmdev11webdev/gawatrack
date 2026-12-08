<?php

use App\Enums\BillingMethod;
use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Enums\PhotoStage;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;

test('job order status enforces valid state machine transitions', function (): void {
    expect(JobOrderStatus::Diagnosing->canTransitionTo(JobOrderStatus::AwaitingApproval))->toBeTrue()
        ->and(JobOrderStatus::Diagnosing->canTransitionTo(JobOrderStatus::WaitingParts))->toBeTrue()
        ->and(JobOrderStatus::Diagnosing->canTransitionTo(JobOrderStatus::Repairing))->toBeTrue()
        ->and(JobOrderStatus::Diagnosing->canTransitionTo(JobOrderStatus::ReadyPickup))->toBeTrue()
        ->and(JobOrderStatus::Diagnosing->canTransitionTo(JobOrderStatus::Claimed))->toBeFalse()
        ->and(JobOrderStatus::AwaitingApproval->canTransitionTo(JobOrderStatus::Repairing))->toBeTrue()
        ->and(JobOrderStatus::AwaitingApproval->canTransitionTo(JobOrderStatus::Claimed))->toBeFalse()
        ->and(JobOrderStatus::Testing->canTransitionTo(JobOrderStatus::ReadyPickup))->toBeTrue()
        ->and(JobOrderStatus::Testing->canTransitionTo(JobOrderStatus::Repairing))->toBeTrue()
        ->and(JobOrderStatus::ReadyPickup->canTransitionTo(JobOrderStatus::Claimed))->toBeTrue()
        ->and(JobOrderStatus::Claimed->allowedTransitions())->toBe([])
        ->and(JobOrderStatus::Claimed->canTransitionTo(JobOrderStatus::Diagnosing))->toBeFalse();
});

test('plan tier exposes authoritative server-side pricing and limits', function (): void {
    expect(PlanTier::Solo499->amountCents())->toBe(49900)
        ->and(PlanTier::Solo499->maxBranches())->toBe(1)
        ->and(PlanTier::Solo499->maxTechnicians())->toBe(1)
        ->and(PlanTier::Shop1199->amountCents())->toBe(119900)
        ->and(PlanTier::Shop1199->maxBranches())->toBe(3)
        ->and(PlanTier::Shop1199->maxTechnicians())->toBe(6);
});

test('subscription status and domain enums expose expected labels and access flags', function (): void {
    expect(SubscriptionStatus::Trialing->allowsWriteAccess())->toBeTrue()
        ->and(SubscriptionStatus::Active->allowsWriteAccess())->toBeTrue()
        ->and(SubscriptionStatus::PastDue->allowsWriteAccess())->toBeFalse()
        ->and(SubscriptionStatus::Canceled->allowsWriteAccess())->toBeFalse()
        ->and(ItemCategory::Phone->label())->toBe('Phone')
        ->and(PhotoStage::Intake->label())->toBe('Intake')
        ->and(UserRole::Owner->label())->toBe('Owner')
        ->and(BillingMethod::Qrph->label())->toBe('QRPh');
});
