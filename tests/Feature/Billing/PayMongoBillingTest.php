<?php

use App\Enums\BillingMethod;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('owner can initiate qrph checkout and poll until webhook activates subscription', function (): void {
    config()->set('services.paymongo.secret_key', 'sk_test_gawatrack');
    config()->set('services.paymongo.base_url', 'https://api.paymongo.com/v1');

    Http::fake([
        'https://api.paymongo.com/v1/payment_intents' => Http::response([
            'data' => ['id' => 'pi_qrph_123'],
        ], 200),
        'https://api.paymongo.com/v1/payment_methods' => Http::response([
            'data' => ['id' => 'pm_qrph_456'],
        ], 200),
        'https://api.paymongo.com/v1/payment_intents/pi_qrph_123/attach' => Http::response([
            'data' => [
                'id' => 'pi_qrph_123',
                'attributes' => [
                    'next_action' => [
                        'code' => [
                            'data' => '00020101021226380012com.paymongo0118PHQR123456789012345204599953036085802PH',
                            'expires_at' => now()->addMinutes(30)->toIso8601String(),
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $organization = Organization::factory()->trialing()->create([
        'plan_tier' => PlanTier::Solo499,
    ]);
    $owner = User::factory()->forOrganization($organization)->owner()->create();

    $this->actingAs($owner);

    $this->get(route('billing.index'))
        ->assertOk()
        ->assertSee('Solo')
        ->assertSee('499')
        ->assertSee('Shop')
        ->assertSee('1,199');

    $component = Livewire::test('pages::billing.index')
        ->call('payWithQrPh', PlanTier::Shop1199->value)
        ->assertSet('showQrPhModal', true)
        ->assertSet('paymentIntentId', 'pi_qrph_123')
        ->assertSee('Scan QR Ph to Pay')
        ->assertSee('1,199.00')
        ->assertSee('<svg', false);

    Http::assertSent(function (Request $request): bool {
        if ($request->url() !== 'https://api.paymongo.com/v1/payment_intents') {
            return false;
        }

        $attributes = $request->data()['data']['attributes'] ?? [];

        return $attributes['amount'] === PlanTier::Shop1199->amountCents()
            && $attributes['currency'] === 'PHP'
            && $attributes['payment_method_allowed'] === ['qrph']
            && $attributes['metadata']['plan_tier'] === PlanTier::Shop1199->value;
    });

    Subscription::factory()->create([
        'organization_id' => $organization->id,
        'plan_tier' => PlanTier::Shop1199,
        'status' => SubscriptionStatus::Active,
        'payment_method' => BillingMethod::Qrph,
        'current_period_ends_at' => now()->addDays(30),
    ]);
    $organization->update([
        'plan_tier' => PlanTier::Shop1199,
        'license_status' => SubscriptionStatus::Active,
    ]);

    $component->call('checkPaymentStatus')
        ->assertSet('showQrPhModal', false);
});

test('owner can initiate bpi auto-debit consent and revoke an active mandate', function (): void {
    config()->set('services.paymongo.secret_key', 'sk_test_gawatrack');
    config()->set('services.paymongo.base_url', 'https://api.paymongo.com/v1');

    Http::fake([
        'https://api.paymongo.com/v1/customers' => Http::response([
            'data' => ['id' => 'cust_bpi_001'],
        ], 200),
        'https://api.paymongo.com/v1/payment_intents' => Http::response([
            'data' => ['id' => 'pi_bpi_002'],
        ], 200),
        'https://api.paymongo.com/v1/payment_methods' => Http::response([
            'data' => ['id' => 'pm_bpi_003'],
        ], 200),
        'https://api.paymongo.com/v1/payment_intents/pi_bpi_002/attach' => Http::response([
            'data' => [
                'id' => 'pi_bpi_002',
                'attributes' => [
                    'next_action' => [
                        'redirect' => [
                            'url' => 'https://secure-auth.paymongo.test/bpi/consent',
                        ],
                    ],
                ],
            ],
        ], 200),
    ]);

    $organization = Organization::factory()->create([
        'plan_tier' => PlanTier::Solo499,
    ]);
    $owner = User::factory()->forOrganization($organization)->owner()->create();

    $this->actingAs($owner);

    Livewire::test('pages::billing.index')
        ->call('enableBpiAutoDebit', PlanTier::Solo499->value)
        ->assertRedirect('https://secure-auth.paymongo.test/bpi/consent');

    $subscription = Subscription::query()->where('organization_id', $organization->id)->firstOrFail();

    expect($subscription->paymongo_customer_id)->toBe('cust_bpi_001');

    $subscription->update([
        'payment_method' => BillingMethod::BpiAutoDebit,
        'paymongo_mandate_id' => 'mand_bpi_live_999',
    ]);

    Livewire::test('pages::billing.index')
        ->assertSee('BPI Auto-Debit Mandate')
        ->assertSee('mand_bpi_live_999')
        ->call('revokeBpiAutoDebit')
        ->assertHasNoErrors();

    expect($subscription->refresh()->paymongo_mandate_id)->toBeNull()
        ->and($subscription->payment_method)->toBe(BillingMethod::Qrph);
});

test('technicians are forbidden from accessing billing', function (): void {
    $organization = Organization::factory()->create();
    $technician = User::factory()->forOrganization($organization)->technician()->create();

    $this->actingAs($technician);

    $this->get(route('billing.index'))->assertForbidden();

    Livewire::test('pages::billing.index')->assertForbidden();
});

test('renew mandates command charges expiring bpi auto-debit subscriptions with idempotency keys', function (): void {
    config()->set('services.paymongo.secret_key', 'sk_test_gawatrack');
    config()->set('services.paymongo.base_url', 'https://api.paymongo.com/v1');

    Http::fake([
        'https://api.paymongo.com/v1/payment_intents' => Http::response([
            'data' => ['id' => 'pi_renew_001'],
        ], 200),
        'https://api.paymongo.com/v1/payment_intents/pi_renew_001/attach' => Http::response([
            'data' => [
                'id' => 'pi_renew_001',
                'attributes' => ['status' => 'succeeded'],
            ],
        ], 200),
    ]);

    $expiringOrg = Organization::factory()->shopTier()->create();
    $expiringSub = Subscription::factory()->create([
        'organization_id' => $expiringOrg->id,
        'plan_tier' => PlanTier::Shop1199,
        'status' => SubscriptionStatus::Active,
        'payment_method' => BillingMethod::BpiAutoDebit,
        'paymongo_customer_id' => 'cust_bpi_expiring',
        'paymongo_mandate_id' => 'mand_bpi_expiring',
        'current_period_ends_at' => now()->addHours(6),
    ]);

    $futureOrg = Organization::factory()->create();
    Subscription::factory()->create([
        'organization_id' => $futureOrg->id,
        'plan_tier' => PlanTier::Solo499,
        'status' => SubscriptionStatus::Active,
        'payment_method' => BillingMethod::BpiAutoDebit,
        'paymongo_customer_id' => 'cust_bpi_future',
        'paymongo_mandate_id' => 'mand_bpi_future',
        'current_period_ends_at' => now()->addDays(15),
    ]);

    $this->artisan('subscriptions:renew-mandates')
        ->expectsOutputToContain('Processed 1 expiring BPI Auto-Debit subscription(s).')
        ->assertExitCode(0);

    Http::assertSentCount(2);
    Http::assertSent(function (Request $request) use ($expiringSub): bool {
        return $request->hasHeader('Idempotency-Key')
            && str_contains($request->header('Idempotency-Key')[0], "gawatrack-renew-{$expiringSub->id}-");
    });
});
