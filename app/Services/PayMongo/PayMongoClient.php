<?php

namespace App\Services\PayMongo;

use App\Enums\BillingMethod;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PayMongoClient
{
    /**
     * Create a QR Ph Payment Intent and attach a QR Ph Payment Method for an organization's SaaS plan.
     *
     * @return array{
     *     payment_intent_id: string,
     *     payment_method_id: string,
     *     qr_image_url: string|null,
     *     qr_code: string|null,
     *     expires_at: string,
     *     amount_cents: int
     * }
     */
    public function createQrPhCheckout(Organization $org, PlanTier $plan): array
    {
        $amountCents = $plan->amountCents();

        $intentResponse = $this->request()->post('/payment_intents', [
            'data' => [
                'attributes' => [
                    'amount' => $amountCents,
                    'currency' => 'PHP',
                    'payment_method_allowed' => ['qrph'],
                    'description' => "GawaTrack {$plan->label()} Subscription",
                    'metadata' => [
                        'organization_id' => (string) $org->id,
                        'plan_tier' => $plan->value,
                        'billing_method' => BillingMethod::Qrph->value,
                    ],
                ],
            ],
        ]);

        $this->ensureSuccess($intentResponse, 'Failed to create PayMongo QR Ph payment intent.');

        $paymentIntentId = (string) $intentResponse->json('data.id');

        $methodResponse = $this->request()->post('/payment_methods', [
            'data' => [
                'attributes' => [
                    'type' => 'qrph',
                    'billing' => [
                        'name' => $org->name,
                        'phone' => $org->contact_viber_or_phone,
                    ],
                ],
            ],
        ]);

        $this->ensureSuccess($methodResponse, 'Failed to create PayMongo QR Ph payment method.');

        $paymentMethodId = (string) $methodResponse->json('data.id');

        $attachResponse = $this->request()->post("/payment_intents/{$paymentIntentId}/attach", [
            'data' => [
                'attributes' => [
                    'payment_method' => $paymentMethodId,
                ],
            ],
        ]);

        $this->ensureSuccess($attachResponse, 'Failed to attach PayMongo QR Ph payment method.');

        $codeAttributes = $attachResponse->json('data.attributes.next_action.code', []);
        $qrImageUrl = is_array($codeAttributes) ? ($codeAttributes['image_url'] ?? null) : null;
        $qrCode = is_array($codeAttributes) ? ($codeAttributes['data'] ?? null) : null;
        $expiresAt = is_array($codeAttributes) && isset($codeAttributes['expires_at'])
            ? (string) $codeAttributes['expires_at']
            : CarbonImmutable::now()->addMinutes(30)->toIso8601String();

        return [
            'payment_intent_id' => $paymentIntentId,
            'payment_method_id' => $paymentMethodId,
            'qr_image_url' => is_string($qrImageUrl) ? $qrImageUrl : null,
            'qr_code' => is_string($qrCode) ? $qrCode : null,
            'expires_at' => $expiresAt,
            'amount_cents' => $amountCents,
        ];
    }

    /**
     * Create or reuse a PayMongo customer and initiate a BPI Direct Online / linked-account mandate consent flow.
     *
     * @return array{
     *     customer_id: string,
     *     payment_intent_id: string,
     *     authorization_url: string,
     *     mandate_id: string|null
     * }
     */
    public function initiateBpiAutoDebitConsent(Organization $org, PlanTier $plan, string $returnUrl): array
    {
        $subscription = Subscription::withoutGlobalScope(OrganizationScope::class)
            ->firstOrCreate(
                ['organization_id' => $org->id],
                [
                    'plan_tier' => $org->plan_tier,
                    'status' => $org->license_status ?? SubscriptionStatus::Trialing,
                ],
            );

        $customerId = $subscription->paymongo_customer_id;

        if ($customerId === null || $customerId === '') {
            $customerResponse = $this->request()->post('/customers', [
                'data' => [
                    'attributes' => [
                        'first_name' => $org->name,
                        'last_name' => 'Shop',
                        'phone' => $org->contact_viber_or_phone,
                        'default_device' => 'phone',
                        'metadata' => [
                            'organization_id' => (string) $org->id,
                        ],
                    ],
                ],
            ]);

            $this->ensureSuccess($customerResponse, 'Failed to create PayMongo customer for BPI Auto-Debit.');

            $customerId = (string) $customerResponse->json('data.id');
            $subscription->update(['paymongo_customer_id' => $customerId]);
        }

        $intentResponse = $this->request()->post('/payment_intents', [
            'data' => [
                'attributes' => [
                    'amount' => $plan->amountCents(),
                    'currency' => 'PHP',
                    'payment_method_allowed' => ['dob'],
                    'setup_future_usage' => [
                        'session_type' => 'on_session',
                        'customer_id' => $customerId,
                    ],
                    'description' => "GawaTrack {$plan->label()} BPI Auto-Debit Enrollment",
                    'metadata' => [
                        'organization_id' => (string) $org->id,
                        'plan_tier' => $plan->value,
                        'billing_method' => BillingMethod::BpiAutoDebit->value,
                    ],
                ],
            ],
        ]);

        $this->ensureSuccess($intentResponse, 'Failed to create PayMongo BPI consent payment intent.');

        $paymentIntentId = (string) $intentResponse->json('data.id');

        $methodResponse = $this->request()->post('/payment_methods', [
            'data' => [
                'attributes' => [
                    'type' => 'dob',
                    'details' => [
                        'bank_code' => 'bpi',
                    ],
                    'billing' => [
                        'name' => $org->name,
                        'phone' => $org->contact_viber_or_phone,
                    ],
                ],
            ],
        ]);

        $this->ensureSuccess($methodResponse, 'Failed to create PayMongo BPI payment method.');

        $paymentMethodId = (string) $methodResponse->json('data.id');

        $attachResponse = $this->request()->post("/payment_intents/{$paymentIntentId}/attach", [
            'data' => [
                'attributes' => [
                    'payment_method' => $paymentMethodId,
                    'return_url' => $returnUrl,
                ],
            ],
        ]);

        $this->ensureSuccess($attachResponse, 'Failed to initiate PayMongo BPI Auto-Debit consent URL.');

        $authorizationUrl = (string) $attachResponse->json('data.attributes.next_action.redirect.url', '');

        if ($authorizationUrl === '') {
            throw new RuntimeException('PayMongo did not return a BPI authorization URL.');
        }

        return [
            'customer_id' => $customerId,
            'payment_intent_id' => $paymentIntentId,
            'authorization_url' => $authorizationUrl,
            'mandate_id' => $paymentMethodId !== '' ? $paymentMethodId : null,
        ];
    }

    /**
     * Charge a stored BPI recurring mandate for monthly subscription renewal.
     *
     * @return array{
     *     payment_intent_id: string,
     *     status: string
     * }
     */
    public function chargeRecurringMandate(
        Subscription $subscription,
        PlanTier $plan,
        ?string $idempotencyKey = null,
    ): array {
        if ($subscription->paymongo_mandate_id === null || $subscription->paymongo_mandate_id === '') {
            throw new RuntimeException('Cannot charge recurring mandate without a stored mandate ID.');
        }

        $headers = $idempotencyKey !== null
            ? ['Idempotency-Key' => "{$idempotencyKey}-intent"]
            : [];

        $intentResponse = $this->request($headers)->post('/payment_intents', [
            'data' => [
                'attributes' => [
                    'amount' => $plan->amountCents(),
                    'currency' => 'PHP',
                    'payment_method_allowed' => ['dob'],
                    'description' => "GawaTrack {$plan->label()} Monthly Renewal",
                    'metadata' => [
                        'organization_id' => (string) $subscription->organization_id,
                        'subscription_id' => (string) $subscription->id,
                        'plan_tier' => $plan->value,
                        'billing_method' => BillingMethod::BpiAutoDebit->value,
                    ],
                ],
            ],
        ]);

        $this->ensureSuccess($intentResponse, 'Failed to create PayMongo recurring renewal payment intent.');

        $paymentIntentId = (string) $intentResponse->json('data.id');

        $attachHeaders = $idempotencyKey !== null
            ? ['Idempotency-Key' => "{$idempotencyKey}-attach"]
            : [];

        $attachResponse = $this->request($attachHeaders)->post("/payment_intents/{$paymentIntentId}/attach", [
            'data' => [
                'attributes' => [
                    'payment_method' => $subscription->paymongo_mandate_id,
                    'customer' => $subscription->paymongo_customer_id,
                ],
            ],
        ]);

        $this->ensureSuccess($attachResponse, 'Failed to charge stored BPI recurring mandate.');

        return [
            'payment_intent_id' => $paymentIntentId,
            'status' => (string) $attachResponse->json('data.attributes.status', 'processing'),
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    protected function request(array $headers = []): PendingRequest
    {
        $baseUrl = (string) config('services.paymongo.base_url', 'https://api.paymongo.com/v1');
        $secretKey = (string) config('services.paymongo.secret_key', '');

        return Http::baseUrl($baseUrl)
            ->withBasicAuth($secretKey, '')
            ->acceptJson()
            ->asJson()
            ->withHeaders($headers)
            ->connectTimeout(5)
            ->timeout(15);
    }

    protected function ensureSuccess(Response $response, string $defaultMessage): void
    {
        if ($response->successful()) {
            return;
        }

        $detail = $response->json('errors.0.detail');

        throw new RuntimeException(
            is_string($detail) && $detail !== '' ? $detail : "{$defaultMessage} (HTTP {$response->status()})"
        );
    }
}
