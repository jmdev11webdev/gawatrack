<?php

namespace App\Actions;

use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\JobOrderLog;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

class CreateJobOrderAction
{
    private const TRACKING_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const TRACKING_LENGTH = 6;

    /**
     * Create a new job order with an unambiguous 6-character tracking code and initial log.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, Branch $branch, array $attributes): JobOrder
    {
        $organization = $actor->organization;

        if ($organization === null || ! $organization->hasActiveSubscription()) {
            throw new AuthorizationException('An active subscription is required to create job orders.');
        }

        if ($branch->organization_id !== $actor->organization_id) {
            throw new AuthorizationException('The selected branch does not belong to your organization.');
        }

        $validated = Validator::make($attributes, [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_contact' => ['required', 'string', 'max:255'],
            'item_category' => ['required', Rule::enum(ItemCategory::class)],
            'item_model' => ['required', 'string', 'max:255'],
            'serial_or_plate' => ['nullable', 'string', 'max:255'],
            'reported_issue' => ['required', 'string', 'max:5000'],
            'estimated_amount_cents' => ['nullable', 'integer', 'min:0'],
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'public_note' => ['nullable', 'string', 'max:2000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        return DB::transaction(function () use ($actor, $branch, $validated): JobOrder {
            $trackingCode = $this->generateUniqueTrackingCode();

            $jobOrder = JobOrder::create([
                'organization_id' => $branch->organization_id,
                'branch_id' => $branch->id,
                'tracking_code' => $trackingCode,
                'customer_name' => $validated['customer_name'],
                'customer_contact' => $validated['customer_contact'],
                'item_category' => $validated['item_category'],
                'item_model' => $validated['item_model'],
                'serial_or_plate' => $validated['serial_or_plate'] ?? null,
                'reported_issue' => $validated['reported_issue'],
                'status' => JobOrderStatus::Diagnosing,
                'estimated_amount_cents' => $validated['estimated_amount_cents'] ?? null,
                'warranty_days' => (int) ($validated['warranty_days'] ?? 0),
            ]);

            JobOrderLog::create([
                'job_order_id' => $jobOrder->id,
                'user_id' => $actor->id,
                'from_status' => null,
                'to_status' => JobOrderStatus::Diagnosing,
                'public_note' => $validated['public_note'] ?? 'Item received for diagnosis.',
                'internal_note' => $validated['internal_note'] ?? null,
            ]);

            return $jobOrder;
        });
    }

    private function generateUniqueTrackingCode(): string
    {
        $alphabet = self::TRACKING_ALPHABET;
        $maxIndex = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $code = '';

            for ($i = 0; $i < self::TRACKING_LENGTH; $i++) {
                $code .= $alphabet[random_int(0, $maxIndex)];
            }

            $exists = JobOrder::withoutGlobalScope(OrganizationScope::class)
                ->where('tracking_code', $code)
                ->exists();

            if (! $exists) {
                return $code;
            }
        }

        throw new RuntimeException('Unable to generate a unique tracking code.');
    }
}
