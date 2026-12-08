<?php

use App\Enums\BillingMethod;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\PaymentEvent;
use App\Models\Subscription;

function signPayMongoPayload(array $payload, string $secret, ?int $timestamp = null): array
{
    $timestamp ??= time();
    $json = json_encode($payload, JSON_THROW_ON_ERROR);
    $hmac = hash_hmac('sha256', "{$timestamp}.{$json}", $secret);

    return [
        'json' => $json,
        'signature' => "t={$timestamp},te={$hmac},li=",
    ];
}

function buildPayMongoPaidWebhook(
    string $eventId,
    Organization $organization,
    PlanTier $planTier,
    int $amountCents,
    string $currency = 'PHP',
    string $billingMethod = 'qrph',
): array {
    return [
        'data' => [
            'id' => $eventId,
            'type' => 'event',
            'attributes' => [
                'type' => 'payment.paid',
                'data' => [
                    'id' => 'pay_test_1001',
                    'type' => 'payment',
                    'attributes' => [
                        'amount' => $amountCents,
                        'currency' => $currency,
                        'source' => [
                            'id' => 'src_test_1001',
                            'type' => $billingMethod === 'bpi_auto_debit' ? 'dob' : 'qrph',
                        ],
                        'metadata' => [
                            'organization_id' => (string) $organization->id,
                            'plan_tier' => $planTier->value,
                            'billing_method' => $billingMethod,
                        ],
                    ],
                ],
            ],
        ],
    ];
}

test('valid signed webhook activates subscription and deduplicates replays', function (): void {
    config()->set('services.paymongo.webhook_secret', 'whsec_test_secret_123');
    config()->set('services.paymongo.mode', 'test');

    $organization = Organization::factory()->pastDue()->create([
        'plan_tier' => PlanTier::Solo499,
    ]);

    $payload = buildPayMongoPaidWebhook(
        'evt_valid_001',
        $organization,
        PlanTier::Shop1199,
        PlanTier::Shop1199->amountCents(),
    );
    $signed = signPayMongoPayload($payload, 'whsec_test_secret_123');

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signed['signature'],
        ],
        $signed['json'],
    )->assertOk()->assertJson([
        'received' => true,
        'duplicate' => false,
    ]);

    $organization->refresh();
    $subscription = Subscription::query()->where('organization_id', $organization->id)->firstOrFail();

    expect($organization->license_status)->toBe(SubscriptionStatus::Active)
        ->and($organization->plan_tier)->toBe(PlanTier::Shop1199)
        ->and($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and($subscription->plan_tier)->toBe(PlanTier::Shop1199)
        ->and($subscription->payment_method)->toBe(BillingMethod::Qrph)
        ->and($subscription->current_period_ends_at)->not->toBeNull();

    $firstPeriodEnd = $subscription->current_period_ends_at;

    // Replay the exact same webhook event_id: returns 200 without extending period end again
    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signed['signature'],
        ],
        $signed['json'],
    )->assertOk()->assertJson([
        'received' => true,
        'duplicate' => true,
    ]);

    expect($subscription->refresh()->current_period_ends_at?->equalTo($firstPeriodEnd))->toBeTrue()
        ->and(PaymentEvent::query()->where('paymongo_event_id', 'evt_valid_001')->count())->toBe(1);
});

test('webhook rejects invalid or missing paymongo signature with 401', function (): void {
    config()->set('services.paymongo.webhook_secret', 'whsec_test_secret_123');
    config()->set('services.paymongo.mode', 'test');

    $organization = Organization::factory()->trialing()->create();
    $payload = buildPayMongoPaidWebhook('evt_bad_sig_001', $organization, PlanTier::Solo499, 49900);
    $json = json_encode($payload, JSON_THROW_ON_ERROR);

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => 't=1733620000,te=tampered_hmac_value,li=',
        ],
        $json,
    )->assertUnauthorized();

    expect(PaymentEvent::query()->where('paymongo_event_id', 'evt_bad_sig_001')->exists())->toBeFalse();
});

test('webhook rejects underpaid or tampered currency payloads without activating subscription', function (): void {
    config()->set('services.paymongo.webhook_secret', 'whsec_test_secret_123');
    config()->set('services.paymongo.mode', 'test');

    $organization = Organization::factory()->canceled()->create([
        'plan_tier' => PlanTier::Solo499,
    ]);

    $underpaidPayload = buildPayMongoPaidWebhook(
        'evt_underpaid_001',
        $organization,
        PlanTier::Shop1199,
        49900,
    );
    $signedUnderpaid = signPayMongoPayload($underpaidPayload, 'whsec_test_secret_123');

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signedUnderpaid['signature'],
        ],
        $signedUnderpaid['json'],
    )->assertUnprocessable();

    $wrongCurrencyPayload = buildPayMongoPaidWebhook(
        'evt_wrong_currency_001',
        $organization,
        PlanTier::Solo499,
        49900,
        'USD',
    );
    $signedWrongCurrency = signPayMongoPayload($wrongCurrencyPayload, 'whsec_test_secret_123');

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signedWrongCurrency['signature'],
        ],
        $signedWrongCurrency['json'],
    )->assertUnprocessable();

    $organization->refresh();

    expect($organization->license_status)->toBe(SubscriptionStatus::Canceled)
        ->and(PaymentEvent::query()->where('paymongo_event_id', 'evt_underpaid_001')->first()?->processed_at)->toBeNull()
        ->and(PaymentEvent::query()->where('paymongo_event_id', 'evt_wrong_currency_001')->first()?->processed_at)->toBeNull();
});

test('payment failed sets past due with 3-day grace period and mandate event saves mandate id', function (): void {
    config()->set('services.paymongo.webhook_secret', 'whsec_test_secret_123');
    config()->set('services.paymongo.mode', 'test');

    $organization = Organization::factory()->create();
    Subscription::factory()->create([
        'organization_id' => $organization->id,
        'status' => SubscriptionStatus::Active,
    ]);

    $mandatePayload = [
        'data' => [
            'id' => 'evt_mandate_001',
            'attributes' => [
                'type' => 'mandate.authorized',
                'data' => [
                    'id' => 'mand_bpi_777',
                    'attributes' => [
                        'customer_id' => 'cust_bpi_777',
                        'metadata' => [
                            'organization_id' => (string) $organization->id,
                        ],
                    ],
                ],
            ],
        ],
    ];
    $signedMandate = signPayMongoPayload($mandatePayload, 'whsec_test_secret_123');

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signedMandate['signature'],
        ],
        $signedMandate['json'],
    )->assertOk();

    $subscription = Subscription::query()->where('organization_id', $organization->id)->firstOrFail();

    expect($subscription->paymongo_mandate_id)->toBe('mand_bpi_777')
        ->and($subscription->payment_method)->toBe(BillingMethod::BpiAutoDebit);

    $failedPayload = [
        'data' => [
            'id' => 'evt_failed_001',
            'attributes' => [
                'type' => 'payment.failed',
                'data' => [
                    'id' => 'pay_failed_001',
                    'attributes' => [
                        'amount' => 49900,
                        'currency' => 'PHP',
                        'metadata' => [
                            'organization_id' => (string) $organization->id,
                        ],
                    ],
                ],
            ],
        ],
    ];
    $signedFailed = signPayMongoPayload($failedPayload, 'whsec_test_secret_123');

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signedFailed['signature'],
        ],
        $signedFailed['json'],
    )->assertOk();

    $subscription->refresh();
    $organization->refresh();

    expect($subscription->status)->toBe(SubscriptionStatus::PastDue)
        ->and($subscription->grace_period_ends_at)->not->toBeNull()
        ->and($organization->license_status)->toBe(SubscriptionStatus::PastDue);
});
