<x-layouts::marketing title="Repair shop job order tracking">
    <section
        x-data="{ shown: false }"
        x-init="requestAnimationFrame(() => shown = true)"
        :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-2'"
        class="border-b border-zinc-200 transition-all duration-500 ease-out dark:border-zinc-800"
    >
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 sm:py-12 lg:grid-cols-2 lg:items-center lg:gap-12 lg:py-16">
            <div class="space-y-5">
                <h1 class="text-3xl font-bold leading-tight tracking-tight sm:text-4xl">
                    {{ "Stop answering 'Gawa na po ba?' 40 times a day." }}
                </h1>

                <p class="text-base text-zinc-600 dark:text-zinc-400">
                    Give every repair a live tracking page with diagnostic photo proof, a thermal claim stub, and one-click customer estimate approval.
                    Customers never pay through the app, so there are no in-app fees on your repair bills.
                </p>

                <div class="flex flex-wrap items-center gap-3">
                    @auth
                        <flux:button variant="primary" :href="route('job-orders.index')">Open Workbench</flux:button>
                    @else
                        <flux:button variant="primary" :href="route('register')">Start Free Trial</flux:button>
                    @endauth
                    <flux:button variant="ghost" href="#pricing">See Pricing</flux:button>
                </div>
            </div>

            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-600">
                <flux:heading size="lg">Track a Repair</flux:heading>
                <flux:text class="mb-4 mt-1 text-sm">
                    Dropped off a device? Enter the claim code printed on your stub.
                </flux:text>

                <livewire:track-lookup />
            </div>
        </div>
    </section>

    <section
        id="workflow"
        x-data="{ shown: false }"
        x-intersect.once="shown = true"
        :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-3'"
        class="scroll-mt-16 border-b border-zinc-200 transition-all duration-500 ease-out dark:border-zinc-800"
    >
        <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
            <flux:heading size="xl">Workflow</flux:heading>

            <ol class="mt-5 grid gap-3 sm:gap-4 md:grid-cols-3">
                @foreach ([
                    ['01', 'Log Intake and Print Thermal Stub', 'Generate a 6-character code and a QR claim stub in 20 seconds.'],
                    ['02', 'Upload Diagnostic Proof and Estimate', "Attach intake and diagnostic photos and push a repair quote to the customer's phone."],
                    ['03', 'Customer Approves Online, Pays at Pickup', 'A timestamped approval moves the unit to repairing. You collect Cash or GCash directly at your counter.'],
                ] as [$number, $title, $body])
                    <li class="rounded-lg border border-zinc-200 bg-white p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-zinc-600">
                        <div class="font-mono text-xs text-zinc-500">{{ $number }}</div>
                        <div class="mt-1 font-semibold">{{ $title }}</div>
                        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $body }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section
        x-data="{ shown: false }"
        x-intersect.once="shown = true"
        :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-3'"
        class="border-b border-zinc-200 transition-all duration-500 ease-out dark:border-zinc-800"
    >
        <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
            <flux:heading size="xl">Built for</flux:heading>

            <ul class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
                @foreach ([
                    ['Phone & Gadget Centers', 'Look up any unit by IMEI or serial and keep a warranty log per repair.'],
                    ['Laptop & PC Techs', 'Track serial numbers and mark jobs as waiting for parts while you source them.'],
                    ['Appliance Repair', 'Record model and serial on intake and log the warranty days you promised.'],
                    ['Auto / Talyer Bays', 'Find jobs by plate number and show owners when a car is waiting on parts.'],
                ] as [$title, $body])
                    <li class="rounded-lg border border-zinc-200 bg-white p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-zinc-600">
                        <div class="font-semibold">{{ $title }}</div>
                        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $body }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section
        id="pricing"
        x-data="{ shown: false }"
        x-intersect.once="shown = true"
        :class="shown ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-3'"
        class="scroll-mt-16 transition-all duration-500 ease-out"
    >
        <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
            <flux:heading size="xl">Pricing</flux:heading>

            <div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-3">
                <div class="flex flex-col justify-between rounded-lg border border-zinc-200 bg-zinc-50 p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-600">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <flux:heading size="lg">Free Trial</flux:heading>
                            <flux:badge size="sm" color="zinc">14 Days</flux:badge>
                        </div>
                        <div class="mt-2 font-mono text-3xl font-bold">
                            ₱0
                            <span class="text-sm font-normal text-zinc-500">/ 14 days</span>
                        </div>

                        <ul class="mt-4 space-y-1.5 border-t border-zinc-200 pt-4 text-sm text-zinc-700 dark:border-zinc-800 dark:text-zinc-300">
                            <li>No card or QR Ph payment required to start</li>
                            <li>1 branch and 1 technician seat included</li>
                            <li>Full job-order intake, thermal stubs &amp; public tracking</li>
                            <li>Diagnostic photo proof &amp; 1-click estimate approval</li>
                        </ul>
                    </div>

                    <div class="mt-5">
                        @auth
                            <flux:button variant="outline" class="w-full" :href="route('job-orders.index')">Open Workbench</flux:button>
                        @else
                            <flux:button variant="outline" class="w-full" :href="route('register')">Start 14-Day Trial</flux:button>
                        @endauth
                    </div>
                </div>

                @foreach (\App\Enums\PlanTier::cases() as $tier)
                    <div class="flex flex-col justify-between rounded-lg border border-zinc-200 bg-white p-5 transition-all duration-200 hover:-translate-y-0.5 hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-950 dark:hover:border-zinc-600">
                        <div>
                            <flux:heading size="lg">{{ $tier->shortName() }}</flux:heading>
                            <div class="mt-2 font-mono text-3xl font-bold">
                                ₱{{ number_format($tier->amountCents() / 100) }}
                                <span class="text-sm font-normal text-zinc-500">/ month</span>
                            </div>

                            <ul class="mt-4 space-y-1.5 border-t border-zinc-200 pt-4 text-sm text-zinc-700 dark:border-zinc-800 dark:text-zinc-300">
                                <li>{{ $tier->maxBranches() }} {{ \Illuminate\Support\Str::plural('branch', $tier->maxBranches()) }}</li>
                                <li>{{ $tier->maxTechnicians() }} technician {{ \Illuminate\Support\Str::plural('seat', $tier->maxTechnicians()) }}</li>
                                <li>Unlimited job orders, claim stubs, and public tracking</li>
                            </ul>
                        </div>

                        <div class="mt-5">
                            @auth
                                <flux:button variant="primary" class="w-full" :href="route('job-orders.index')">Open Workbench</flux:button>
                            @else
                                <flux:button variant="primary" class="w-full" :href="route('register')">Start Free Trial</flux:button>
                            @endauth
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">
                Shop subscriptions billed via PayMongo QR Ph or optional BPI Auto-Debit. Zero transaction fees on your customers' repair bills.
            </p>
        </div>
    </section>
</x-layouts::marketing>
