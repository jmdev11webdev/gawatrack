<?php

use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\PaymentEvent;
use App\Models\SecurityAuditLog;
use App\Models\Subscription;

function signAttackWebhook(array $payload, string $secret, int $timestamp, string $key = 'te'): array
{
    $json = json_encode($payload, JSON_THROW_ON_ERROR);
    $hmac = hash_hmac('sha256', "{$timestamp}.{$json}", $secret);

    return [
        'json' => $json,
        'signature' => "t={$timestamp},{$key}={$hmac}",
    ];
}

function buildAttackPaidPayload(string $eventId, Organization $org, PlanTier $tier, int $amountCents): array
{
    return [
        'data' => [
            'id' => $eventId,
            'type' => 'event',
            'attributes' => [
                'type' => 'payment.paid',
                'data' => [
                    'id' => 'pay_attack_1',
                    'attributes' => [
                        'amount' => $amountCents,
                        'currency' => 'PHP',
                        'metadata' => [
                            'organization_id' => (string) $org->id,
                            'plan_tier' => $tier->value,
                        ],
                    ],
                ],
            ],
        ],
    ];
}

test('forged signature, stale timestamp, and test signature in production are rejected with 401 and audited', function (): void {
    config()->set('services.paymongo.webhook_secret', 'whsec_attack_test');
    config()->set('services.paymongo.mode', 'test');

    $org = Organization::factory()->pastDue()->create();
    $payload = buildAttackPaidPayload('evt_attack_sig', $org, PlanTier::Solo499, 49900);

    // 1. Forged HMAC signature
    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => 't='.time().',te=forged_hmac',
        ],
        json_encode($payload, JSON_THROW_ON_ERROR),
    )->assertUnauthorized();

    // 2. Stale timestamp (> 5 minutes old)
    $staleSigned = signAttackWebhook($payload, 'whsec_attack_test', time() - 305, 'te');

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $staleSigned['signature'],
        ],
        $staleSigned['json'],
    )->assertUnauthorized();

    // 3. Test signature (te=) rejected when app is in production environment
    $originalEnv = app()->environment();
    app()->detectEnvironment(fn () => 'production');

    try {
        $freshTestSigned = signAttackWebhook($payload, 'whsec_attack_test', time(), 'te');

        $this->call(
            'POST',
            route('webhooks.paymongo'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_PAYMONGO_SIGNATURE' => $freshTestSigned['signature'],
            ],
            $freshTestSigned['json'],
        )->assertUnauthorized();
    } finally {
        app()->detectEnvironment(fn () => $originalEnv);
    }

    expect(SecurityAuditLog::query()->where('event_type', 'paymongo.signature_failed')->count())->toBe(3)
        ->and($org->refresh()->license_status)->toBe(SubscriptionStatus::PastDue);
});

test('replayed event id and underpaid webhook attacks cannot extend or activate subscription', function (): void {
    config()->set('services.paymongo.webhook_secret', 'whsec_attack_test');
    config()->set('services.paymongo.mode', 'test');

    $org = Organization::factory()->canceled()->create(['plan_tier' => PlanTier::Solo499]);

    // Underpaid attack: claiming shop_1199 for 100 centavos
    $underpaid = buildAttackPaidPayload('evt_underpaid_attack', $org, PlanTier::Shop1199, 100);
    $signedUnderpaid = signAttackWebhook($underpaid, 'whsec_attack_test', time(), 'te');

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

    expect($org->refresh()->license_status)->toBe(SubscriptionStatus::Canceled)
        ->and(SecurityAuditLog::query()->where('event_type', 'paymongo.amount_mismatch')->exists())->toBeTrue();

    // Valid activation followed by immediate replay
    $valid = buildAttackPaidPayload('evt_replay_attack', $org, PlanTier::Shop1199, 119900);
    $signedValid = signAttackWebhook($valid, 'whsec_attack_test', time(), 'te');

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signedValid['signature'],
        ],
        $signedValid['json'],
    )->assertOk();

    $sub = Subscription::query()->where('organization_id', $org->id)->firstOrFail();
    $periodEnd = $sub->current_period_ends_at;

    $this->call(
        'POST',
        route('webhooks.paymongo'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_PAYMONGO_SIGNATURE' => $signedValid['signature'],
        ],
        $signedValid['json'],
    )->assertOk()->assertJson(['duplicate' => true]);

    expect($sub->refresh()->current_period_ends_at?->equalTo($periodEnd))->toBeTrue()
        ->and(PaymentEvent::query()->where('paymongo_event_id', 'evt_replay_attack')->count())->toBe(1);
});
