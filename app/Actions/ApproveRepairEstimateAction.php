<?php

namespace App\Actions;

use App\Enums\JobOrderStatus;
use App\Models\JobOrder;
use App\Models\JobOrderLog;
use App\Models\Scopes\OrganizationScope;
use DomainException;
use Illuminate\Support\Facades\DB;

class ApproveRepairEstimateAction
{
    public function __construct(
        private readonly RecordSecurityAuditAction $audit,
    ) {}

    /**
     * Idempotently record public customer approval for a repair estimate.
     *
     * @throws DomainException
     */
    public function handle(JobOrder $jobOrder, ?string $publicNote = null): JobOrder
    {
        return DB::transaction(function () use ($jobOrder, $publicNote): JobOrder {
            /** @var JobOrder $lockedOrder */
            $lockedOrder = JobOrder::withoutGlobalScope(OrganizationScope::class)
                ->lockForUpdate()
                ->findOrFail($jobOrder->id);

            if ($lockedOrder->estimate_approved_at !== null) {
                return $lockedOrder;
            }

            if ($lockedOrder->status !== JobOrderStatus::AwaitingApproval) {
                throw new DomainException('Job order is not awaiting estimate approval.');
            }

            if ($lockedOrder->estimated_amount_cents === null || $lockedOrder->estimated_amount_cents <= 0) {
                throw new DomainException('A repair estimate amount must be set before approval.');
            }

            $previousStatus = $lockedOrder->status;
            $lockedOrder->estimate_approved_at = now();
            $lockedOrder->status = JobOrderStatus::Repairing;
            $lockedOrder->save();

            JobOrderLog::create([
                'job_order_id' => $lockedOrder->id,
                'user_id' => null,
                'from_status' => $previousStatus,
                'to_status' => JobOrderStatus::Repairing,
                'public_note' => $publicNote ?? 'Customer approved the repair estimate.',
            ]);

            $this->audit->handle(
                eventType: 'job_order.estimate_approved',
                organizationId: $lockedOrder->organization_id,
                context: [
                    'job_order_id' => $lockedOrder->id,
                    'tracking_code' => $lockedOrder->tracking_code,
                    'estimated_amount_cents' => $lockedOrder->estimated_amount_cents,
                ],
            );

            return $lockedOrder->refresh();
        });
    }
}
