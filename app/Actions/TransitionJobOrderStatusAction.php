<?php

namespace App\Actions;

use App\Enums\JobOrderStatus;
use App\Models\JobOrder;
use App\Models\JobOrderLog;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class TransitionJobOrderStatusAction
{
    /**
     * Atomically validate and transition a job order's status and append an audit log.
     *
     * @throws AuthorizationException
     * @throws DomainException
     */
    public function handle(
        JobOrder $jobOrder,
        JobOrderStatus $nextStatus,
        ?User $actor = null,
        ?string $publicNote = null,
        ?string $internalNote = null,
        ?int $estimatedAmountCents = null,
    ): JobOrder {
        if ($actor !== null && ($actor->organization_id === null || $actor->organization_id !== $jobOrder->organization_id)) {
            throw new AuthorizationException('You are not authorized to update this job order.');
        }

        if ($estimatedAmountCents !== null && $estimatedAmountCents < 0) {
            throw new DomainException('Estimated amount cannot be negative.');
        }

        return DB::transaction(function () use ($jobOrder, $nextStatus, $actor, $publicNote, $internalNote, $estimatedAmountCents): JobOrder {
            /** @var JobOrder $lockedOrder */
            $lockedOrder = JobOrder::withoutGlobalScope(OrganizationScope::class)
                ->lockForUpdate()
                ->findOrFail($jobOrder->id);

            $previousStatus = $lockedOrder->status;

            if (! $previousStatus->canTransitionTo($nextStatus)) {
                throw new DomainException(
                    "Invalid status transition from {$previousStatus->value} to {$nextStatus->value}."
                );
            }

            $lockedOrder->status = $nextStatus;

            if ($estimatedAmountCents !== null) {
                $lockedOrder->estimated_amount_cents = $estimatedAmountCents;
            }

            if ($nextStatus === JobOrderStatus::Claimed && $lockedOrder->claimed_at === null) {
                $lockedOrder->claimed_at = now();
            }

            $lockedOrder->save();

            JobOrderLog::create([
                'job_order_id' => $lockedOrder->id,
                'user_id' => $actor?->id,
                'from_status' => $previousStatus,
                'to_status' => $nextStatus,
                'public_note' => $publicNote,
                'internal_note' => $internalNote,
            ]);

            return $lockedOrder->refresh();
        });
    }
}
