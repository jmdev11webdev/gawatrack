<?php

namespace App\Actions;

use App\Enums\BillingMethod;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\PaymentEvent;
use App\Models\Scopes\OrganizationScope;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessPayMongoWebhookAction
{
    public function __construct(
        private readonly RecordSecurityAuditAction $audit,
    ) {}

    /**
     * Idempotently process a PayMongo webhook payload inside a transaction.
     *
     * @param  array<string, mixed>  $payload
     * @return array{duplicate: bool, accepted: bool, reason: string|null}
     */
    public function handle(array $payload): array
    {
        $eventId = (string) data_get($payload, 'data.id', '');
        $eventType = (string) data_get($payload, 'data.attributes.type', '');

        if ($eventId === '' || $eventType === '') {
            return [
                'duplicate' => false,
                'accepted' => false,
                'reason' => 'Malformed PayMongo webhook payload.',
            ];
        }

        return DB::transaction(function () use ($payload, $eventId, $eventType): array {
            $alreadyRecorded = PaymentEvent::withoutGlobalScope(OrganizationScope::class)
                ->where('paymongo_event_id', $eventId)
                ->lockForUpdate()
                ->exists();

            if ($alreadyRecorded) {
                return [
                    'duplicate' => true,
                    'accepted' => true,
                    'reason' => null,
                ];
            }

            /** @var array<string, mixed> $resourceAttributes */
            $resourceAttributes = data_get($payload, 'data.attributes.data.attributes', []);

            /** @var array<string, mixed> $metadata */
            $metadata = data_get($resourceAttributes, 'metadata')
                ?: data_get($resourceAttributes, 'payments.0.attributes.metadata', []);

            $rawAmount = data_get($resourceAttributes, 'amount')
                ?? data_get($resourceAttributes, 'payments.0.attributes.amount');
            $amountCents = is_numeric($rawAmount) ? (int) $rawAmount : null;

            $currency = strtoupper((string) (
                data_get($resourceAttributes, 'currency')
                ?? data_get($resourceAttributes, 'payments.0.attributes.currency', '')
            ));

            $organizationId = isset($metadata['organization_id']) && is_numeric($metadata['organization_id'])
                ? (int) $metadata['organization_id']
                : null;

            $organization = $organizationId !== null
                ? Organization::query()->lockForUpdate()->find($organizationId)
                : null;

            try {
                $paymentEvent = PaymentEvent::create([
                    'organization_id' => $organization?->id,
                    'paymongo_event_id' => $eventId,
                    'event_type' => $eventType,
                    'amount_cents' => $amountCents,
                    'payload_json' => $payload,
                    'processed_at' => null,
                ]);
            } catch (UniqueConstraintViolationException) {
                return [
                    'duplicate' => true,
                    'accepted' => true,
                    'reason' => null,
                ];
            }

            if ($eventType === 'payment.paid') {
                $planTier = PlanTier::tryFrom((string) ($metadata['plan_tier'] ?? ''));

                if (
                    $organization === null
                    || $planTier === null
                    || $currency !== 'PHP'
                    || $amountCents !== $planTier->amountCents()
                ) {
                    Log::warning('PayMongo payment.paid webhook rejected due to amount, currency, or metadata mismatch.', [
                        'paymongo_event_id' => $eventId,
                        'organization_id' => $organizationId,
                        'plan_tier' => $metadata['plan_tier'] ?? null,
                        'amount_cents' => $amountCents,
                        'expected_cents' => $planTier?->amountCents(),
                        'currency' => $currency,
                    ]);

                    $this->audit->handle(
                        eventType: 'paymongo.amount_mismatch',
                        organizationId: $organization?->id,
                        context: [
                            'paymongo_event_id' => $eventId,
                            'plan_tier' => $metadata['plan_tier'] ?? null,
                            'amount_cents' => $amountCents,
                            'expected_cents' => $planTier?->amountCents(),
                            'currency' => $currency,
                        ],
                    );

                    return [
                        'duplicate' => false,
                        'accepted' => false,
                        'reason' => 'Payment amount, currency, or plan metadata mismatch.',
                    ];
                }

                $subscription = Subscription::withoutGlobalScope(OrganizationScope::class)
                    ->lockForUpdate()
                    ->firstOrNew(['organization_id' => $organization->id]);

                $billingMethod = BillingMethod::tryFrom((string) ($metadata['billing_method'] ?? ''))
                    ?? $this->inferBillingMethod($resourceAttributes)
                    ?? $subscription->payment_method
                    ?? BillingMethod::Qrph;

                $basePeriodEnd = ($subscription->status === SubscriptionStatus::Active
                    && $subscription->current_period_ends_at !== null
                    && $subscription->current_period_ends_at->isFuture())
                    ? $subscription->current_period_ends_at
                    : CarbonImmutable::now();

                $subscription->plan_tier = $planTier;
                $subscription->status = SubscriptionStatus::Active;
                $subscription->payment_method = $billingMethod;
                $subscription->current_period_ends_at = $basePeriodEnd->addDays(30);
                $subscription->grace_period_ends_at = null;

                $mandateId = $this->extractMandateId($payload, $resourceAttributes);

                if ($billingMethod === BillingMethod::BpiAutoDebit && $mandateId !== null) {
                    $subscription->paymongo_mandate_id = $mandateId;
                }

                $customerId = $this->extractCustomerId($resourceAttributes);

                if ($customerId !== null) {
                    $subscription->paymongo_customer_id = $customerId;
                }

                $subscription->save();

                $organization->update([
                    'plan_tier' => $planTier,
                    'license_status' => SubscriptionStatus::Active,
                ]);

                $paymentEvent->update(['processed_at' => now()]);

                $this->audit->handle(
                    eventType: 'subscription.activated',
                    organizationId: $organization->id,
                    context: [
                        'paymongo_event_id' => $eventId,
                        'plan_tier' => $planTier->value,
                        'payment_method' => $billingMethod->value,
                        'amount_cents' => $amountCents,
                    ],
                );

                return [
                    'duplicate' => false,
                    'accepted' => true,
                    'reason' => null,
                ];
            }

            if (in_array($eventType, ['mandate.authorized', 'payment_method.attached', 'customer.payment_method.created'], true)) {
                if ($organization !== null) {
                    $subscription = Subscription::withoutGlobalScope(OrganizationScope::class)
                        ->lockForUpdate()
                        ->firstOrNew(['organization_id' => $organization->id]);

                    $subscription->plan_tier ??= $organization->plan_tier;
                    $subscription->status ??= $organization->license_status;
                    $subscription->payment_method = BillingMethod::BpiAutoDebit;

                    $mandateId = $this->extractMandateId($payload, $resourceAttributes);

                    if ($mandateId !== null) {
                        $subscription->paymongo_mandate_id = $mandateId;
                    }

                    $customerId = $this->extractCustomerId($resourceAttributes);

                    if ($customerId !== null) {
                        $subscription->paymongo_customer_id = $customerId;
                    }

                    $subscription->save();

                    $this->audit->handle(
                        eventType: 'subscription.mandate_authorized',
                        organizationId: $organization->id,
                        context: [
                            'paymongo_event_id' => $eventId,
                            'mandate_id' => $subscription->paymongo_mandate_id,
                        ],
                    );
                }

                $paymentEvent->update(['processed_at' => now()]);

                return [
                    'duplicate' => false,
                    'accepted' => true,
                    'reason' => null,
                ];
            }

            if ($eventType === 'payment.failed') {
                if ($organization !== null) {
                    $subscription = Subscription::withoutGlobalScope(OrganizationScope::class)
                        ->lockForUpdate()
                        ->firstOrNew(['organization_id' => $organization->id]);

                    $subscription->plan_tier ??= $organization->plan_tier;
                    $subscription->status = SubscriptionStatus::PastDue;
                    $subscription->grace_period_ends_at = CarbonImmutable::now()->addDays(3);
                    $subscription->save();

                    $organization->update([
                        'license_status' => SubscriptionStatus::PastDue,
                    ]);

                    $this->audit->handle(
                        eventType: 'subscription.past_due',
                        organizationId: $organization->id,
                        context: [
                            'paymongo_event_id' => $eventId,
                            'grace_period_ends_at' => $subscription->grace_period_ends_at->toIso8601String(),
                        ],
                    );
                }

                $paymentEvent->update(['processed_at' => now()]);

                return [
                    'duplicate' => false,
                    'accepted' => true,
                    'reason' => null,
                ];
            }

            $paymentEvent->update(['processed_at' => now()]);

            return [
                'duplicate' => false,
                'accepted' => true,
                'reason' => null,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $resourceAttributes
     */
    private function inferBillingMethod(array $resourceAttributes): ?BillingMethod
    {
        $sourceType = (string) data_get($resourceAttributes, 'source.type', '');

        return match ($sourceType) {
            'qrph' => BillingMethod::Qrph,
            'dob', 'bpi' => BillingMethod::BpiAutoDebit,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $resourceAttributes
     */
    private function extractMandateId(array $payload, array $resourceAttributes): ?string
    {
        $candidate = data_get($resourceAttributes, 'mandate_id')
            ?? data_get($resourceAttributes, 'payment_method_id')
            ?? data_get($resourceAttributes, 'source.id')
            ?? data_get($payload, 'data.attributes.data.id');

        return is_string($candidate) && $candidate !== '' ? $candidate : null;
    }

    /**
     * @param  array<string, mixed>  $resourceAttributes
     */
    private function extractCustomerId(array $resourceAttributes): ?string
    {
        $candidate = data_get($resourceAttributes, 'customer_id')
            ?? data_get($resourceAttributes, 'customer');

        return is_string($candidate) && $candidate !== '' ? $candidate : null;
    }
}
