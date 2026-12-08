<?php

use App\Actions\RecordSecurityAuditAction;
use App\Enums\BillingMethod;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Subscription;
use App\Services\PayMongo\PayMongoClient;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Shop Billing')] class extends Component
{
    use AuthorizesRequests;

    public bool $showQrPhModal = false;

    #[Locked]
    public string $selectedPlanTier = '';

    #[Locked]
    public ?string $qrImageUrl = null;

    #[Locked]
    public ?string $qrCodePayload = null;

    #[Locked]
    public ?string $qrExpiresAt = null;

    #[Locked]
    public ?int $qrExpiresAtUnix = null;

    #[Locked]
    public ?string $paymentIntentId = null;

    #[Locked]
    public ?string $baselinePeriodEnd = null;

    public ?string $billingError = null;

    public function mount(): void
    {
        $this->authorizeOwner();
    }

    #[Computed]
    public function organization(): Organization
    {
        $this->authorizeOwner();

        /** @var Organization $organization */
        $organization = Auth::user()->organization()->with('subscription')->firstOrFail();

        return $organization;
    }

    #[Computed]
    public function subscription(): ?Subscription
    {
        return $this->organization->subscription;
    }

    #[Computed]
    public function qrSvg(): ?string
    {
        if ($this->qrCodePayload === null || $this->qrCodePayload === '') {
            return null;
        }

        $renderer = new ImageRenderer(
            new RendererStyle(200, 1),
            new SvgImageBackEnd,
        );
        $writer = new Writer($renderer);

        return (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($this->qrCodePayload));
    }

    public function payWithQrPh(string $planTier, PayMongoClient $client): void
    {
        $this->authorizeOwner();
        $this->billingError = null;

        $plan = PlanTier::from($planTier);
        $org = $this->organization;

        try {
            $checkout = $client->createQrPhCheckout($org, $plan);
        } catch (RuntimeException $e) {
            $this->billingError = $e->getMessage();

            return;
        }

        $expiresAt = CarbonImmutable::parse($checkout['expires_at']);

        $this->selectedPlanTier = $plan->value;
        $this->paymentIntentId = $checkout['payment_intent_id'];
        $this->qrImageUrl = $checkout['qr_image_url'];
        $this->qrCodePayload = $checkout['qr_code'];
        $this->qrExpiresAt = $expiresAt->format('M d, Y h:i A');
        $this->qrExpiresAtUnix = $expiresAt->getTimestamp();
        $this->baselinePeriodEnd = $org->subscription?->current_period_ends_at?->toIso8601String();
        $this->showQrPhModal = true;

        unset($this->qrSvg);
    }

    public function checkPaymentStatus(): void
    {
        $this->authorizeOwner();

        if (! $this->showQrPhModal) {
            return;
        }

        unset($this->organization, $this->subscription);

        $org = $this->organization;
        $currentEnd = $org->subscription?->current_period_ends_at?->toIso8601String();

        $activated = $org->license_status === SubscriptionStatus::Active
            && ($this->baselinePeriodEnd === null || $currentEnd !== $this->baselinePeriodEnd);

        if ($activated) {
            $this->showQrPhModal = false;
            $this->reset(['qrImageUrl', 'qrCodePayload', 'qrExpiresAt', 'qrExpiresAtUnix', 'paymentIntentId', 'baselinePeriodEnd']);

            Flux::toast(variant: 'success', text: 'Subscription payment confirmed and activated.');
        }
    }

    public function enableBpiAutoDebit(string $planTier, PayMongoClient $client): void
    {
        $this->authorizeOwner();
        $this->billingError = null;

        $plan = PlanTier::from($planTier);
        $org = $this->organization;

        try {
            $consent = $client->initiateBpiAutoDebitConsent(
                $org,
                $plan,
                route('billing.index', ['bpi_consent' => 'returned']),
            );
        } catch (RuntimeException $e) {
            $this->billingError = $e->getMessage();

            return;
        }

        $this->redirect($consent['authorization_url'], navigate: false);
    }

    public function revokeBpiAutoDebit(RecordSecurityAuditAction $audit): void
    {
        $this->authorizeOwner();

        $subscription = $this->subscription;

        if ($subscription !== null) {
            $previousMandateId = $subscription->paymongo_mandate_id;

            $subscription->update([
                'paymongo_mandate_id' => null,
                'payment_method' => BillingMethod::Qrph,
            ]);

            $audit->handle(
                eventType: 'subscription.mandate_revoked',
                organizationId: $subscription->organization_id,
                context: [
                    'subscription_id' => $subscription->id,
                    'previous_mandate_id' => $previousMandateId,
                ],
            );
        }

        unset($this->organization, $this->subscription);

        Flux::toast(variant: 'success', text: 'BPI Auto-Debit mandate revoked.');
    }

    public function statusBadgeColor(SubscriptionStatus $status): string
    {
        return match ($status) {
            SubscriptionStatus::Active => 'emerald',
            SubscriptionStatus::Trialing => 'zinc',
            SubscriptionStatus::PastDue => 'amber',
            SubscriptionStatus::Canceled => 'red',
        };
    }

    private function authorizeOwner(): void
    {
        $user = Auth::user();

        if ($user === null || ! $user->isOwner() || $user->organization_id === null) {
            abort(403, 'Only shop owners can manage subscription billing.');
        }
    }
}; ?>

@php($org = $this->organization)
@php($sub = $this->subscription)

<section class="w-full max-w-4xl space-y-6">
    <div>
        <flux:heading size="xl">Shop Subscription &amp; Billing</flux:heading>
        <flux:text class="mt-0.5 text-sm">
            Manage your monthly GawaTrack SaaS plan via QR Ph or optional BPI Auto-Debit.
        </flux:text>
    </div>

    @if ($billingError)
        <flux:callout variant="danger" icon="exclamation-circle">
            <flux:callout.heading>Billing request failed</flux:callout.heading>
            <flux:callout.text>{{ $billingError }}</flux:callout.text>
        </flux:callout>
    @endif

    @if (request()->query('bpi_consent') === 'returned')
        <flux:callout variant="secondary" icon="information-circle">
            <flux:callout.heading>BPI authorization submitted</flux:callout.heading>
            <flux:callout.text>
                Your BPI Auto-Debit authorization is being finalized via PayMongo webhook.
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1">
                <div class="text-xs font-medium uppercase tracking-wider text-zinc-500">
                    Current Subscription
                </div>
                <div class="flex items-center gap-2.5">
                    <flux:heading size="lg">{{ $org->plan_tier->label() }}</flux:heading>
                    <flux:badge size="sm" :color="$this->statusBadgeColor($org->license_status)">
                        {{ $org->license_status->label() }}
                    </flux:badge>
                </div>
                <flux:text class="text-xs text-zinc-500">
                    Organization: {{ $org->name }}
                </flux:text>
            </div>

            <div class="space-y-1 text-left text-xs sm:text-right">
                @if ($sub?->current_period_ends_at)
                    <div class="text-zinc-600 dark:text-zinc-300">
                        Renews / Ends:
                        <span class="font-mono font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $sub->current_period_ends_at->format('M d, Y') }}
                        </span>
                    </div>
                @elseif ($org->trial_ends_at)
                    <div class="text-zinc-600 dark:text-zinc-300">
                        Trial Ends:
                        <span class="font-mono font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $org->trial_ends_at->format('M d, Y') }}
                        </span>
                    </div>
                @endif

                @if ($sub?->grace_period_ends_at && $org->license_status === SubscriptionStatus::PastDue)
                    <div class="text-zinc-600 dark:text-zinc-300">
                        Grace Period Ends:
                        <span class="font-mono font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $sub->grace_period_ends_at->format('M d, Y h:i A') }}
                        </span>
                    </div>
                @endif

                <div class="text-zinc-500">
                    Method: {{ $sub?->payment_method?->label() ?? 'Not configured' }}
                </div>
            </div>
        </div>

        @if ($sub?->paymongo_mandate_id)
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 pt-4 text-xs dark:border-zinc-700">
                <div class="flex items-center gap-2">
                    <span class="font-medium text-zinc-900 dark:text-zinc-100">BPI Auto-Debit Mandate</span>
                    <flux:badge size="sm" color="emerald">Active</flux:badge>
                    <span class="font-mono text-zinc-500">{{ $sub->paymongo_mandate_id }}</span>
                </div>

                <flux:button
                    size="xs"
                    variant="danger"
                    wire:click="revokeBpiAutoDebit"
                    data-test="revoke-bpi-button"
                >
                    Revoke Auto-Debit
                </flux:button>
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        @foreach (PlanTier::cases() as $tier)
            @php($isCurrent = $org->plan_tier === $tier)
            <div
                wire:key="plan-card-{{ $tier->value }}"
                class="flex flex-col justify-between rounded-lg border p-5 {{ $isCurrent ? 'border-zinc-900 bg-white dark:border-zinc-200 dark:bg-zinc-900' : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900' }}"
            >
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <flux:heading size="lg">
                            {{ $tier === PlanTier::Solo499 ? 'Solo' : 'Shop' }}
                        </flux:heading>
                        @if ($isCurrent)
                            <flux:badge size="sm" color="zinc">Current Plan</flux:badge>
                        @endif
                    </div>

                    <div class="font-mono text-2xl font-bold text-zinc-900 dark:text-zinc-100">
                        ₱{{ number_format($tier->amountCents() / 100, 0) }}
                        <span class="text-xs font-normal text-zinc-500">/ month</span>
                    </div>

                    <ul class="space-y-1.5 border-t border-zinc-200 pt-3 text-xs text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">
                        <li>Up to {{ $tier->maxBranches() }} {{ $tier->maxBranches() === 1 ? 'branch' : 'branches' }}</li>
                        <li>Up to {{ $tier->maxTechnicians() }} {{ $tier->maxTechnicians() === 1 ? 'technician' : 'technicians' }}</li>
                        <li>Unlimited job orders, thermal stubs &amp; public tracking</li>
                    </ul>
                </div>

                <div class="mt-5 flex flex-col gap-2">
                    <flux:button
                        variant="primary"
                        wire:click="payWithQrPh('{{ $tier->value }}')"
                        data-test="pay-qrph-{{ $tier->value }}"
                    >
                        Pay with QR Ph
                    </flux:button>

                    <flux:button
                        variant="outline"
                        wire:click="enableBpiAutoDebit('{{ $tier->value }}')"
                        data-test="enable-bpi-{{ $tier->value }}"
                    >
                        Enable BPI Auto-Debit
                    </flux:button>
                </div>
            </div>
        @endforeach
    </div>

    <flux:modal wire:model="showQrPhModal" class="max-w-md">
        @if ($showQrPhModal)
            @php($modalPlan = PlanTier::tryFrom($selectedPlanTier) ?? $org->plan_tier)
            <div wire:poll.3s="checkPaymentStatus" class="space-y-4 text-center">
                <div>
                    <flux:heading size="lg">Scan QR Ph to Pay</flux:heading>
                    <flux:text class="mt-1 text-xs">
                        {{ $modalPlan->label() }} • Amount:
                        <span class="font-mono font-semibold">₱{{ number_format($modalPlan->amountCents() / 100, 2) }}</span>
                    </flux:text>
                </div>

                <div class="flex justify-center">
                    <div class="inline-block rounded-lg border border-zinc-200 bg-white p-3">
                        @if ($qrImageUrl)
                            <img src="{{ $qrImageUrl }}" alt="PayMongo QR Ph Code" class="h-48 w-48 object-contain" />
                        @elseif ($this->qrSvg)
                            {!! $this->qrSvg !!}
                        @endif
                    </div>
                </div>

                @if ($qrExpiresAtUnix)
                    <div
                        x-data="{
                            expiresAt: {{ $qrExpiresAtUnix }},
                            remaining: '',
                            tick() {
                                const diff = Math.max(0, this.expiresAt - Math.floor(Date.now() / 1000));
                                const mins = String(Math.floor(diff / 60)).padStart(2, '0');
                                const secs = String(diff % 60).padStart(2, '0');
                                this.remaining = diff > 0 ? `${mins}:${secs}` : 'Expired';
                            }
                        }"
                        x-init="tick(); setInterval(() => tick(), 1000)"
                        class="space-y-1 text-xs text-zinc-600 dark:text-zinc-300"
                    >
                        <div>
                            Expires in <span class="font-mono font-semibold" x-text="remaining"></span>
                            @if ($qrExpiresAt)
                                <span class="text-zinc-500">({{ $qrExpiresAt }})</span>
                            @endif
                        </div>
                        <div class="text-zinc-500">
                            Waiting for payment confirmation... This modal closes automatically once confirmed.
                        </div>
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button variant="ghost" wire:click="$set('showQrPhModal', false)">
                        Close
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
