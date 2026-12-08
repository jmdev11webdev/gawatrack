<?php

use App\Actions\ApproveRepairEstimateAction;
use App\Enums\JobOrderStatus;
use App\Models\JobOrder;
use App\Models\Scopes\OrganizationScope;
use Flux\Flux;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public')] #[Title('Repair Status Tracker')] class extends Component
{
    #[Locked]
    public string $trackingCode = '';

    public function mount(string $trackingCode): void
    {
        $jobOrder = JobOrder::findByTrackingCode($trackingCode);

        if ($jobOrder === null) {
            abort(404);
        }

        $this->trackingCode = $jobOrder->tracking_code;
    }

    #[Computed]
    public function jobOrder(): JobOrder
    {
        $jobOrder = JobOrder::withoutGlobalScope(OrganizationScope::class)
            ->with([
                'organization',
                'branch',
                'photos',
                'logs' => function (HasMany $query): void {
                    $query->select([
                        'id',
                        'job_order_id',
                        'from_status',
                        'to_status',
                        'public_note',
                        'created_at',
                    ])->orderByDesc('id');
                },
            ])
            ->where('tracking_code', $this->trackingCode)
            ->first();

        if ($jobOrder === null) {
            abort(404);
        }

        return $jobOrder;
    }

    public function approveEstimate(ApproveRepairEstimateAction $action): void
    {
        $rateLimitKey = 'public-estimate-approve:'.(request()->ip() ?? 'unknown').'|'.strtoupper($this->trackingCode);

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            abort(429, 'Too many estimate approval attempts. Please try again later.');
        }

        RateLimiter::hit($rateLimitKey, 60);

        $jobOrder = JobOrder::findByTrackingCode($this->trackingCode);

        if ($jobOrder === null) {
            abort(404);
        }

        try {
            $action->handle($jobOrder, 'Customer approved the repair estimate via public tracking page.');
        } catch (DomainException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        unset($this->jobOrder);

        Flux::toast(variant: 'success', text: 'Repair estimate approved. The workshop has been notified.');
    }
}; ?>

@php($order = $this->jobOrder)
@php($stages = JobOrderStatus::cases())
@php($currentIndex = array_search($order->status, $stages, true))

<div class="space-y-5">
    <header class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <div class="text-xs font-medium uppercase tracking-wider text-zinc-500">
                    Repair Status Tracker
                </div>
                <flux:heading size="xl" class="mt-1">
                    {{ $order->organization->name }}
                </flux:heading>
                @if ($order->branch)
                    <flux:text class="mt-0.5 text-sm">
                        {{ $order->branch->name }} • {{ $order->branch->address }}
                    </flux:text>
                @endif
                <flux:text class="mt-1 text-xs text-zinc-500">
                    Shop Viber / Phone: {{ $order->organization->contact_viber_or_phone }}
                </flux:text>
            </div>

            <div class="flex flex-col items-start gap-1.5 sm:items-end">
                <span class="rounded border border-zinc-300 bg-zinc-50 px-2.5 py-1 font-mono text-sm font-bold tracking-widest text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                    {{ $order->tracking_code }}
                </span>
                <flux:badge size="sm" :color="$order->status->badgeColor()">
                    {{ $order->status->label() }}
                </flux:badge>
            </div>
        </div>
    </header>

    <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading size="sm">Repair Stage Progress</flux:heading>

        <ol class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
            @foreach ($stages as $index => $stage)
                @php($isCompletedOrCurrent = $currentIndex !== false && $index <= $currentIndex)
                @php($isCurrent = $currentIndex === $index)
                <li
                    wire:key="track-stage-{{ $stage->value }}"
                    class="rounded border px-2.5 py-2 text-xs {{ $isCurrent ? 'border-zinc-900 bg-zinc-900 text-white dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-900' : ($isCompletedOrCurrent ? 'border-zinc-400 bg-zinc-100 text-zinc-900 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100' : 'border-zinc-200 text-zinc-400 dark:border-zinc-800 dark:text-zinc-500') }}"
                >
                    <div class="font-mono text-[10px] opacity-75">0{{ $index + 1 }}</div>
                    <div class="mt-0.5 font-medium">{{ $stage->label() }}</div>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading size="sm">Item Details</flux:heading>

        <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs text-zinc-500">Item</dt>
                <dd class="font-medium text-zinc-900 dark:text-zinc-100">
                    {{ $order->item_model }} ({{ $order->item_category->label() }})
                </dd>
            </div>
            <div>
                <dt class="text-xs text-zinc-500">Serial / Plate</dt>
                <dd class="font-mono text-xs text-zinc-900 dark:text-zinc-100">
                    {{ $order->serial_or_plate ?: 'Not specified' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-zinc-500">Warranty</dt>
                <dd class="text-zinc-900 dark:text-zinc-100">
                    {{ $order->warranty_days }} {{ $order->warranty_days === 1 ? 'day' : 'days' }}
                </dd>
            </div>
            <div>
                <dt class="text-xs text-zinc-500">Reported Issue</dt>
                <dd class="text-zinc-900 dark:text-zinc-100">{{ $order->reported_issue }}</dd>
            </div>
        </dl>
    </section>

    @if ($order->status === JobOrderStatus::AwaitingApproval && $order->estimated_amount_cents !== null && $order->estimated_amount_cents > 0)
        <section class="rounded-lg border border-zinc-900 bg-white p-5 dark:border-zinc-200 dark:bg-zinc-900">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500">
                        Repair Estimate Awaiting Your Approval
                    </div>
                    <div class="mt-1 font-mono text-2xl font-bold text-zinc-900 dark:text-zinc-100">
                        ₱{{ number_format($order->estimated_amount_cents / 100, 2) }}
                    </div>
                    <flux:text class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">
                        Payment is settled directly at the shop upon pickup.
                    </flux:text>
                </div>

                <flux:button
                    variant="primary"
                    wire:click="approveEstimate"
                    data-test="approve-estimate-button"
                >
                    Approve Repair Estimate
                </flux:button>
            </div>
        </section>
    @elseif ($order->estimated_amount_cents !== null && $order->estimated_amount_cents > 0)
        <section class="rounded-lg border border-zinc-200 bg-white p-4 text-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-zinc-600 dark:text-zinc-400">Quoted Repair Estimate</span>
                <span class="font-mono font-semibold text-zinc-900 dark:text-zinc-100">
                    ₱{{ number_format($order->estimated_amount_cents / 100, 2) }}
                </span>
            </div>
            <div class="mt-1 text-xs text-zinc-500">
                @if ($order->estimate_approved_at !== null)
                    Approved on {{ $order->estimate_approved_at->format('M d, Y h:i A') }}.
                @endif
                Payment is settled directly at the shop upon pickup.
            </div>
        </section>
    @endif

    @if ($order->photos->isNotEmpty())
        <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <flux:heading size="sm">Diagnostic &amp; Repair Photos</flux:heading>

            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($order->photos as $photo)
                    <figure wire:key="track-photo-{{ $photo->id }}" class="overflow-hidden rounded border border-zinc-200 dark:border-zinc-700">
                        <img
                            src="{{ $photo->signedUrl($order->tracking_code) }}"
                            alt="{{ $photo->caption ?: $photo->stage->label() }}"
                            class="h-44 w-full object-cover"
                        />
                        <figcaption class="p-2.5 text-xs">
                            <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $photo->stage->label() }}</span>
                            @if ($photo->caption)
                                <p class="mt-0.5 text-zinc-600 dark:text-zinc-400">{{ $photo->caption }}</p>
                            @endif
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <flux:heading size="sm">Repair Timeline</flux:heading>

        <ol class="mt-3 space-y-3">
            @forelse ($order->logs as $log)
                <li wire:key="track-log-{{ $log->id }}" class="border-l-2 border-zinc-300 pl-3 text-sm dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $log->to_status->label() }}
                        </span>
                        <span class="text-zinc-500">
                            {{ $log->created_at?->format('M d, Y h:i A') }}
                        </span>
                    </div>
                    @if (filled($log->public_note))
                        <p class="mt-1 text-xs text-zinc-700 dark:text-zinc-300">{{ $log->public_note }}</p>
                    @endif
                </li>
            @empty
                <li class="text-xs text-zinc-500">No timeline updates yet.</li>
            @endforelse
        </ol>
    </section>
</div>
