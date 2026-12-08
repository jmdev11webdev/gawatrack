<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Claim Stub {{ $jobOrder->tracking_code }} - {{ $jobOrder->organization->name }}</title>
        @vite(['resources/css/app.css'])
        <style>
            @media print {
                @page {
                    size: 80mm auto;
                    margin: 4mm;
                }
                .no-print {
                    display: none !important;
                }
                body {
                    background: #ffffff !important;
                    color: #000000 !important;
                }
            }
        </style>
    </head>
    <body class="bg-zinc-100 p-4 text-zinc-900 antialiased">
        <div class="no-print mx-auto mb-4 flex max-w-[80mm] items-center justify-between gap-2">
            <a href="{{ route('job-orders.index') }}" class="text-xs font-medium text-zinc-700 underline">
                Back to Workbench
            </a>
            <button
                type="button"
                onclick="window.print()"
                class="rounded bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-800"
            >
                Print Stub
            </button>
        </div>

        <main class="mx-auto w-full max-w-[80mm] border border-zinc-300 bg-white p-4 font-mono text-xs text-black">
            <header class="border-b border-dashed border-zinc-400 pb-3 text-center">
                <div class="text-sm font-bold uppercase tracking-tight">{{ $jobOrder->organization->name }}</div>
                @if ($jobOrder->branch)
                    <div class="mt-0.5 text-[11px]">{{ $jobOrder->branch->name }}</div>
                    <div class="text-[10px] text-zinc-700">{{ $jobOrder->branch->address }}</div>
                @endif
                <div class="mt-1 text-[11px]">Viber / Tel: {{ $jobOrder->organization->contact_viber_or_phone }}</div>
            </header>

            <section class="border-b border-dashed border-zinc-400 py-3 text-center">
                <div class="text-[10px] uppercase tracking-widest text-zinc-600">Claim &amp; Tracking Code</div>
                <div class="mt-1 text-2xl font-bold tracking-[0.25em]">{{ $jobOrder->tracking_code }}</div>
                <div class="mt-1 text-[10px] text-zinc-600">
                    Logged: {{ $jobOrder->created_at?->format('M d, Y h:i A') }}
                </div>
            </section>

            <section class="space-y-1.5 border-b border-dashed border-zinc-400 py-3">
                <div class="flex justify-between gap-2">
                    <span class="text-zinc-600">Customer:</span>
                    <span class="text-right font-semibold">{{ $jobOrder->customer_name }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-zinc-600">Contact:</span>
                    <span class="text-right">{{ $jobOrder->customer_contact }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-zinc-600">Category:</span>
                    <span class="text-right">{{ $jobOrder->item_category->label() }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-zinc-600">Model:</span>
                    <span class="text-right font-semibold">{{ $jobOrder->item_model }}</span>
                </div>
                @if ($jobOrder->serial_or_plate)
                    <div class="flex justify-between gap-2">
                        <span class="text-zinc-600">Serial/Plate:</span>
                        <span class="text-right">{{ $jobOrder->serial_or_plate }}</span>
                    </div>
                @endif
                <div class="flex justify-between gap-2">
                    <span class="text-zinc-600">Warranty:</span>
                    <span class="text-right">{{ $jobOrder->warranty_days }} {{ $jobOrder->warranty_days === 1 ? 'day' : 'days' }}</span>
                </div>
                <div class="pt-1">
                    <div class="text-zinc-600">Reported Issue:</div>
                    <div class="mt-0.5 text-[11px] leading-snug">{{ $jobOrder->reported_issue }}</div>
                </div>
            </section>

            <section class="flex flex-col items-center pt-3 text-center">
                <div class="inline-block border border-zinc-300 bg-white p-1.5">
                    {!! $qrSvg !!}
                </div>
                <div class="mt-2 text-[10px] uppercase tracking-wider text-zinc-600">
                    Scan to track repair &amp; approve estimate
                </div>
                <div class="mt-0.5 break-all text-[10px] text-zinc-700">
                    {{ $trackUrl }}
                </div>
                <div class="mt-3 border-t border-dashed border-zinc-400 pt-2 text-[10px] text-zinc-600">
                    Present this stub upon claiming. Repair payment is settled directly at the shop.
                </div>
            </section>
        </main>
    </body>
</html>
