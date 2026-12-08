<?php

use App\Actions\AttachJobOrderPhotoAction;
use App\Actions\CreateJobOrderAction;
use App\Actions\TransitionJobOrderStatusAction;
use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Enums\PhotoStage;
use App\Models\Branch;
use App\Models\JobOrder;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Job Orders Workbench')] class extends Component
{
    use AuthorizesRequests, WithFileUploads, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $statusFilter = 'all';

    public bool $showCreateModal = false;

    public int|string $branchId = '';

    public string $customerName = '';

    public string $customerContact = '';

    public string $itemCategory = 'phone';

    public string $itemModel = '';

    public string $serialOrPlate = '';

    public string $reportedIssue = '';

    public string $estimatedAmount = '';

    public int|string $warrantyDays = 30;

    public string $initialPublicNote = '';

    public string $initialInternalNote = '';

    public bool $showDetailModal = false;

    #[Locked]
    public ?int $selectedJobOrderId = null;

    public string $nextStatus = '';

    public string $transitionEstimatedAmount = '';

    public string $transitionPublicNote = '';

    public string $transitionInternalNote = '';

    public string $photoStage = 'diagnostic';

    public mixed $photoUpload = null;

    public string $photoCaption = '';

    public function mount(): void
    {
        $firstBranch = $this->branches->first();

        if ($firstBranch !== null) {
            $this->branchId = $firstBranch->id;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter = $status;
        $this->resetPage();
    }

    /**
     * @return Collection<int, Branch>
     */
    #[Computed]
    public function branches(): Collection
    {
        return Branch::query()->orderBy('name')->get();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function statusCounts(): array
    {
        $counts = JobOrder::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count): int => (int) $count)
            ->all();

        $counts['all'] = array_sum($counts);

        return $counts;
    }

    /**
     * @return LengthAwarePaginator<int, JobOrder>
     */
    #[Computed]
    public function jobOrders(): LengthAwarePaginator
    {
        return JobOrder::query()
            ->with('branch')
            ->when(
                $this->statusFilter !== 'all',
                fn ($query) => $query->where('status', $this->statusFilter),
            )
            ->when(
                filled($this->search),
                function ($query): void {
                    $term = '%'.trim($this->search).'%';

                    $query->where(function ($subQuery) use ($term): void {
                        $subQuery->where('tracking_code', 'like', $term)
                            ->orWhere('serial_or_plate', 'like', $term)
                            ->orWhere('customer_name', 'like', $term)
                            ->orWhere('item_model', 'like', $term);
                    });
                },
            )
            ->latest('id')
            ->paginate(15);
    }

    #[Computed]
    public function selectedJobOrder(): ?JobOrder
    {
        if ($this->selectedJobOrderId === null) {
            return null;
        }

        return JobOrder::query()
            ->with(['branch', 'logs.user', 'photos'])
            ->find($this->selectedJobOrderId);
    }

    #[Computed]
    public function canCreateJobOrder(): bool
    {
        return Auth::user()?->can('create', JobOrder::class) ?? false;
    }

    public function openCreateModal(): void
    {
        $this->authorize('create', JobOrder::class);

        $this->resetValidation();
        $this->showCreateModal = true;
    }

    public function createJobOrder(CreateJobOrderAction $action): void
    {
        $this->authorize('create', JobOrder::class);

        $validated = $this->validate([
            'branchId' => ['required', 'integer'],
            'customerName' => ['required', 'string', 'max:255'],
            'customerContact' => ['required', 'string', 'max:255'],
            'itemCategory' => ['required', Rule::enum(ItemCategory::class)],
            'itemModel' => ['required', 'string', 'max:255'],
            'serialOrPlate' => ['nullable', 'string', 'max:255'],
            'reportedIssue' => ['required', 'string', 'max:5000'],
            'estimatedAmount' => ['nullable', 'numeric', 'min:0'],
            'warrantyDays' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'initialPublicNote' => ['nullable', 'string', 'max:2000'],
            'initialInternalNote' => ['nullable', 'string', 'max:2000'],
        ]);

        $branch = Branch::query()->findOrFail((int) $validated['branchId']);
        $this->authorize('view', $branch);

        $estimatedAmountCents = filled($validated['estimatedAmount'])
            ? (int) round((float) $validated['estimatedAmount'] * 100)
            : null;

        $jobOrder = $action->handle(Auth::user(), $branch, [
            'customer_name' => $validated['customerName'],
            'customer_contact' => $validated['customerContact'],
            'item_category' => $validated['itemCategory'],
            'item_model' => $validated['itemModel'],
            'serial_or_plate' => filled($validated['serialOrPlate']) ? $validated['serialOrPlate'] : null,
            'reported_issue' => $validated['reportedIssue'],
            'estimated_amount_cents' => $estimatedAmountCents,
            'warranty_days' => (int) ($validated['warrantyDays'] ?? 0),
            'public_note' => filled($validated['initialPublicNote']) ? $validated['initialPublicNote'] : null,
            'internal_note' => filled($validated['initialInternalNote']) ? $validated['initialInternalNote'] : null,
        ]);

        $this->reset([
            'customerName',
            'customerContact',
            'itemModel',
            'serialOrPlate',
            'reportedIssue',
            'estimatedAmount',
            'initialPublicNote',
            'initialInternalNote',
        ]);
        $this->itemCategory = ItemCategory::Phone->value;
        $this->warrantyDays = 30;
        $this->showCreateModal = false;

        unset($this->jobOrders, $this->statusCounts);

        Flux::toast(variant: 'success', text: "Job order {$jobOrder->tracking_code} created.");
    }

    public function inspectJobOrder(int $jobOrderId): void
    {
        $jobOrder = JobOrder::query()->findOrFail($jobOrderId);
        $this->authorize('view', $jobOrder);

        $this->selectedJobOrderId = $jobOrder->id;
        $transitions = $jobOrder->status->allowedTransitions();
        $this->nextStatus = $transitions[0]->value ?? '';
        $this->transitionEstimatedAmount = $jobOrder->estimated_amount_cents !== null
            ? number_format($jobOrder->estimated_amount_cents / 100, 2, '.', '')
            : '';
        $this->transitionPublicNote = '';
        $this->transitionInternalNote = '';
        $this->photoStage = PhotoStage::Diagnostic->value;
        $this->photoUpload = null;
        $this->photoCaption = '';
        $this->resetValidation();

        unset($this->selectedJobOrder);

        $this->showDetailModal = true;
    }

    public function transitionStatus(TransitionJobOrderStatusAction $action): void
    {
        $jobOrder = JobOrder::query()->findOrFail((int) $this->selectedJobOrderId);
        $this->authorize('update', $jobOrder);

        $validated = $this->validate([
            'nextStatus' => ['required', Rule::enum(JobOrderStatus::class)],
            'transitionEstimatedAmount' => ['nullable', 'numeric', 'min:0'],
            'transitionPublicNote' => ['nullable', 'string', 'max:2000'],
            'transitionInternalNote' => ['nullable', 'string', 'max:2000'],
        ]);

        $estimatedAmountCents = filled($validated['transitionEstimatedAmount'])
            ? (int) round((float) $validated['transitionEstimatedAmount'] * 100)
            : null;

        try {
            $updated = $action->handle(
                $jobOrder,
                JobOrderStatus::from($validated['nextStatus']),
                Auth::user(),
                filled($validated['transitionPublicNote']) ? $validated['transitionPublicNote'] : null,
                filled($validated['transitionInternalNote']) ? $validated['transitionInternalNote'] : null,
                $estimatedAmountCents,
            );
        } catch (DomainException $e) {
            $this->addError('nextStatus', $e->getMessage());

            return;
        }

        $transitions = $updated->status->allowedTransitions();
        $this->nextStatus = $transitions[0]->value ?? '';
        $this->transitionPublicNote = '';
        $this->transitionInternalNote = '';

        unset($this->selectedJobOrder, $this->jobOrders, $this->statusCounts);

        Flux::toast(variant: 'success', text: "Updated {$updated->tracking_code} to {$updated->status->label()}.");
    }

    public function attachPhoto(AttachJobOrderPhotoAction $action): void
    {
        $jobOrder = JobOrder::query()->findOrFail((int) $this->selectedJobOrderId);
        $this->authorize('update', $jobOrder);

        $validated = $this->validate([
            'photoStage' => ['required', Rule::enum(PhotoStage::class)],
            'photoUpload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'photoCaption' => ['nullable', 'string', 'max:255'],
        ]);

        $action->handle(
            $jobOrder,
            PhotoStage::from($validated['photoStage']),
            $this->photoUpload,
            filled($validated['photoCaption']) ? $validated['photoCaption'] : null,
            Auth::user(),
        );

        $this->photoUpload = null;
        $this->photoCaption = '';

        unset($this->selectedJobOrder);

        Flux::toast(variant: 'success', text: 'Photo attached to job order.');
    }
}; ?>

<section class="w-full space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Job Orders</flux:heading>
            <flux:text class="mt-0.5 text-sm">
                Intake, diagnostics, status updates, and thermal claim stubs.
            </flux:text>
        </div>

        <div class="flex items-center gap-2">
            @if ($this->canCreateJobOrder)
                <flux:button variant="primary" icon="plus" wire:click="openCreateModal" data-test="new-job-order-button">
                    New Job Order
                </flux:button>
            @else
                <flux:button variant="primary" icon="plus" disabled>
                    Subscription Required
                </flux:button>
            @endif
        </div>
    </div>

    @if (! $this->canCreateJobOrder)
        <flux:callout variant="warning" icon="exclamation-triangle">
            <flux:callout.heading>Read-only billing mode</flux:callout.heading>
            <flux:callout.text>
                Your shop subscription is inactive. Existing job orders remain viewable, but new intake is paused until billing is updated.
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Filter job orders by status">
            <flux:button
                size="sm"
                :variant="$statusFilter === 'all' ? 'primary' : 'ghost'"
                wire:click="setStatusFilter('all')"
            >
                All ({{ $this->statusCounts['all'] ?? 0 }})
            </flux:button>

            @foreach (JobOrderStatus::cases() as $status)
                <flux:button
                    wire:key="status-tab-{{ $status->value }}"
                    size="sm"
                    :variant="$statusFilter === $status->value ? 'primary' : 'ghost'"
                    wire:click="setStatusFilter('{{ $status->value }}')"
                >
                    {{ $status->label() }} ({{ $this->statusCounts[$status->value] ?? 0 }})
                </flux:button>
            @endforeach
        </div>

        <div class="w-full lg:w-80">
            <flux:input
                wire:model.live.debounce.250ms="search"
                icon="magnifying-glass"
                placeholder="Search code, serial, customer, model..."
                clearable
            />
        </div>
    </div>

    <div class="overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-medium uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-2.5">Code</th>
                        <th class="px-4 py-2.5">Customer</th>
                        <th class="px-4 py-2.5">Item &amp; Serial/Plate</th>
                        <th class="px-4 py-2.5">Branch</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5 text-right">Estimate</th>
                        <th class="px-4 py-2.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($this->jobOrders as $jobOrder)
                        <tr wire:key="job-order-row-{{ $jobOrder->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-800/40">
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold tracking-wider text-zinc-900 dark:text-zinc-100">
                                {{ $jobOrder->tracking_code }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $jobOrder->customer_name }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $jobOrder->customer_contact }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $jobOrder->item_model }}
                                    <span class="text-xs font-normal text-zinc-500">({{ $jobOrder->item_category->label() }})</span>
                                </div>
                                <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $jobOrder->serial_or_plate ?: 'No serial/plate' }}
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                {{ $jobOrder->branch?->name }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <flux:badge size="sm" :color="$jobOrder->status->badgeColor()">
                                    {{ $jobOrder->status->label() }}
                                </flux:badge>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-xs text-zinc-900 dark:text-zinc-100">
                                @if ($jobOrder->estimated_amount_cents !== null)
                                    ₱{{ number_format($jobOrder->estimated_amount_cents / 100, 2) }}
                                @else
                                    <span class="text-zinc-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <flux:button size="xs" variant="outline" wire:click="inspectJobOrder({{ $jobOrder->id }})">
                                        Inspect
                                    </flux:button>
                                    <flux:button size="xs" variant="ghost" :href="route('job-orders.stub', $jobOrder)" target="_blank">
                                        Stub
                                    </flux:button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                No job orders match the current filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $this->jobOrders->links() }}
    </div>

    {{-- New Job Order Intake Flyout --}}
    <flux:modal wire:model="showCreateModal" variant="flyout" class="max-w-lg">
        <form wire:submit="createJobOrder" class="space-y-4">
            <div>
                <flux:heading size="lg">New Job Order Intake</flux:heading>
                <flux:text class="mt-1 text-sm">Log a customer item for repair diagnostics and generate a tracking code.</flux:text>
            </div>

            <flux:field>
                <flux:label>Branch</flux:label>
                <flux:select wire:model="branchId" required>
                    @foreach ($this->branches as $branch)
                        <flux:select.option wire:key="branch-opt-{{ $branch->id }}" value="{{ $branch->id }}">
                            {{ $branch->name }}
                        </flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="branchId" />
            </flux:field>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Customer Name</flux:label>
                    <flux:input wire:model="customerName" placeholder="e.g. Clarissa Bautista" required />
                    <flux:error name="customerName" />
                </flux:field>

                <flux:field>
                    <flux:label>Mobile / Viber</flux:label>
                    <flux:input wire:model="customerContact" placeholder="+63 917 000 0000" required />
                    <flux:error name="customerContact" />
                </flux:field>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <flux:field>
                    <flux:label>Category</flux:label>
                    <flux:select wire:model="itemCategory" required>
                        @foreach (ItemCategory::cases() as $category)
                            <flux:select.option wire:key="cat-opt-{{ $category->value }}" value="{{ $category->value }}">
                                {{ $category->label() }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="itemCategory" />
                </flux:field>

                <flux:field>
                    <flux:label>Item Model</flux:label>
                    <flux:input wire:model="itemModel" placeholder="e.g. iPhone 14 Pro" required />
                    <flux:error name="itemModel" />
                </flux:field>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <flux:field class="sm:col-span-1">
                    <flux:label>Serial / Plate</flux:label>
                    <flux:input wire:model="serialOrPlate" placeholder="Optional" />
                    <flux:error name="serialOrPlate" />
                </flux:field>

                <flux:field>
                    <flux:label>Initial Estimate (₱)</flux:label>
                    <flux:input wire:model="estimatedAmount" type="number" step="0.01" min="0" placeholder="0.00" />
                    <flux:error name="estimatedAmount" />
                </flux:field>

                <flux:field>
                    <flux:label>Warranty (Days)</flux:label>
                    <flux:input wire:model="warrantyDays" type="number" min="0" max="65535" />
                    <flux:error name="warrantyDays" />
                </flux:field>
            </div>

            <flux:field>
                <flux:label>Reported Issue</flux:label>
                <flux:textarea wire:model="reportedIssue" rows="3" placeholder="Describe customer complaint and visible damage..." required />
                <flux:error name="reportedIssue" />
            </flux:field>

            <flux:field>
                <flux:label>Customer-Visible Intake Note</flux:label>
                <flux:input wire:model="initialPublicNote" placeholder="Optional note shown on public tracker" />
                <flux:error name="initialPublicNote" />
            </flux:field>

            <flux:field>
                <flux:label>Internal Tech Note (Staff Only)</flux:label>
                <flux:input wire:model="initialInternalNote" placeholder="Hidden from customer tracker" />
                <flux:error name="initialInternalNote" />
            </flux:field>

            <div class="flex justify-end gap-2 pt-2">
                <flux:button variant="ghost" type="button" wire:click="$set('showCreateModal', false)">
                    Cancel
                </flux:button>
                <flux:button variant="primary" type="submit">
                    Create Job Order
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Job Order Detail Flyout --}}
    <flux:modal wire:model="showDetailModal" variant="flyout" class="max-w-2xl">
        @if ($this->selectedJobOrder)
            @php($order = $this->selectedJobOrder)
            <div class="space-y-6">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-200 pb-4 dark:border-zinc-700">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-lg font-bold tracking-widest text-zinc-900 dark:text-zinc-100">
                                {{ $order->tracking_code }}
                            </span>
                            <flux:badge size="sm" :color="$order->status->badgeColor()">
                                {{ $order->status->label() }}
                            </flux:badge>
                        </div>
                        <flux:text class="mt-1 text-sm">
                            {{ $order->item_model }} ({{ $order->item_category->label() }}) • {{ $order->customer_name }} ({{ $order->customer_contact }})
                        </flux:text>
                        <flux:text class="text-xs text-zinc-500">
                            Branch: {{ $order->branch?->name }} • Serial/Plate: {{ $order->serial_or_plate ?: 'N/A' }} • Warranty: {{ $order->warranty_days }} days
                        </flux:text>
                    </div>

                    <div class="flex items-center gap-2">
                        <flux:button size="sm" variant="outline" :href="route('track.show', $order->tracking_code)" target="_blank">
                            Public Tracker
                        </flux:button>
                        <flux:button size="sm" variant="primary" icon="printer" :href="route('job-orders.stub', $order)" target="_blank">
                            Print Stub
                        </flux:button>
                    </div>
                </div>

                <div class="rounded-md border border-zinc-200 bg-zinc-50 p-3 text-sm dark:border-zinc-700 dark:bg-zinc-800/40">
                    <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Reported Issue</div>
                    <p class="mt-1 text-zinc-900 dark:text-zinc-100">{{ $order->reported_issue }}</p>
                    @if ($order->estimated_amount_cents !== null)
                        <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-zinc-600 dark:text-zinc-300">
                            <span>Estimate: <strong class="font-mono text-zinc-900 dark:text-zinc-100">₱{{ number_format($order->estimated_amount_cents / 100, 2) }}</strong></span>
                            @if ($order->estimate_approved_at !== null)
                                <span>Approved {{ $order->estimate_approved_at->format('M d, Y h:i A') }}</span>
                            @endif
                        </div>
                    @endif
                </div>

                @if (count($order->status->allowedTransitions()) > 0)
                    <form wire:submit="transitionStatus" class="space-y-3 rounded-md border border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:heading size="sm">Update Status &amp; Estimate</flux:heading>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <flux:field>
                                <flux:label>Next Status</flux:label>
                                <flux:select wire:model="nextStatus" required>
                                    @foreach ($order->status->allowedTransitions() as $allowedStatus)
                                        <flux:select.option wire:key="next-status-{{ $allowedStatus->value }}" value="{{ $allowedStatus->value }}">
                                            {{ $allowedStatus->label() }}
                                        </flux:select.option>
                                    @endforeach
                                </flux:select>
                                <flux:error name="nextStatus" />
                            </flux:field>

                            <flux:field>
                                <flux:label>Estimate Amount (₱)</flux:label>
                                <flux:input wire:model="transitionEstimatedAmount" type="number" step="0.01" min="0" placeholder="Leave blank to keep" />
                                <flux:error name="transitionEstimatedAmount" />
                            </flux:field>
                        </div>

                        <flux:field>
                            <flux:label>Public Note (Visible on Customer Tracker)</flux:label>
                            <flux:input wire:model="transitionPublicNote" placeholder="e.g. Diagnostic complete, ready for approval." />
                            <flux:error name="transitionPublicNote" />
                        </flux:field>

                        <flux:field>
                            <flux:label>Internal Note (Staff Only)</flux:label>
                            <flux:input wire:model="transitionInternalNote" placeholder="e.g. Parts supplier ETA tomorrow 2 PM." />
                            <flux:error name="transitionInternalNote" />
                        </flux:field>

                        <div class="flex justify-end">
                            <flux:button variant="primary" size="sm" type="submit">
                                Save Transition
                            </flux:button>
                        </div>
                    </form>
                @endif

                <form wire:submit="attachPhoto" class="space-y-3 rounded-md border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:heading size="sm">Attach Diagnostic / Repair Photo</flux:heading>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <flux:field>
                            <flux:label>Stage</flux:label>
                            <flux:select wire:model="photoStage">
                                @foreach (PhotoStage::cases() as $stage)
                                    <flux:select.option wire:key="photo-stage-{{ $stage->value }}" value="{{ $stage->value }}">
                                        {{ $stage->label() }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:error name="photoStage" />
                        </flux:field>

                        <flux:field>
                            <flux:label>Caption</flux:label>
                            <flux:input wire:model="photoCaption" placeholder="Optional description" />
                            <flux:error name="photoCaption" />
                        </flux:field>
                    </div>

                    <flux:field>
                        <flux:label>Image (JPG, PNG, WEBP up to 5MB)</flux:label>
                        <input
                            type="file"
                            wire:model="photoUpload"
                            accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-xs text-zinc-600 file:mr-3 file:rounded-md file:border file:border-zinc-300 file:bg-zinc-100 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-zinc-900 hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:border-zinc-600 dark:file:bg-zinc-800 dark:file:text-zinc-100"
                        />
                        <flux:error name="photoUpload" />
                    </flux:field>

                    <div class="flex justify-end">
                        <flux:button variant="outline" size="sm" type="submit">
                            Upload Photo
                        </flux:button>
                    </div>

                    @if ($order->photos->isNotEmpty())
                        <div class="grid grid-cols-2 gap-3 pt-2 sm:grid-cols-3">
                            @foreach ($order->photos as $photo)
                                <div wire:key="detail-photo-{{ $photo->id }}" class="overflow-hidden rounded border border-zinc-200 dark:border-zinc-700">
                                    <img
                                        src="{{ $photo->signedUrl() }}"
                                        alt="{{ $photo->caption ?: $photo->stage->label() }}"
                                        class="h-24 w-full object-cover"
                                    />
                                    <div class="p-2 text-xs">
                                        <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $photo->stage->label() }}</div>
                                        @if ($photo->caption)
                                            <div class="truncate text-zinc-500">{{ $photo->caption }}</div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </form>

                <div class="space-y-3">
                    <flux:heading size="sm">Activity Timeline</flux:heading>

                    <div class="space-y-2.5">
                        @forelse ($order->logs->sortByDesc('id') as $log)
                            <div wire:key="detail-log-{{ $log->id }}" class="rounded-md border border-zinc-200 p-3 text-xs dark:border-zinc-700">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $log->from_status ? $log->from_status->label().' → ' : '' }}{{ $log->to_status->label() }}
                                    </span>
                                    <span class="text-zinc-500">
                                        {{ $log->user?->name ?? 'Customer' }} • {{ $log->created_at?->format('M d, Y h:i A') }}
                                    </span>
                                </div>

                                @if (filled($log->public_note))
                                    <div class="mt-2 rounded bg-zinc-50 p-2 dark:bg-zinc-800/60">
                                        <span class="font-medium uppercase tracking-wider text-zinc-500">Public:</span>
                                        <span class="text-zinc-800 dark:text-zinc-200">{{ $log->public_note }}</span>
                                    </div>
                                @endif

                                @if (filled($log->internal_note))
                                    <div class="mt-1.5 rounded border border-dashed border-zinc-300 p-2 dark:border-zinc-600">
                                        <span class="font-medium uppercase tracking-wider text-zinc-500">Internal Only:</span>
                                        <span class="text-zinc-700 dark:text-zinc-300">{{ $log->internal_note }}</span>
                                    </div>
                                @endif
                            </div>
                        @empty
                            <flux:text class="text-xs text-zinc-500">No log entries recorded yet.</flux:text>
                        @endforelse
                    </div>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
