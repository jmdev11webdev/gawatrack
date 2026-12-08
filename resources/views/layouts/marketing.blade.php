<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        @include('partials.head')
    </head>
    <body
        x-data="{ mobileNavOpen: false }"
        @keydown.escape.window="mobileNavOpen = false"
        class="min-h-screen bg-white text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100"
    >
        <header class="sticky top-0 z-40 border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
            <nav class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6" aria-label="Primary">
                <div class="flex items-center gap-6">
                    <a href="{{ route('home') }}" class="flex items-center gap-2 text-base font-bold tracking-tight">
                        <x-app-logo-icon class="size-7 rounded-sm" />
                        <span>GawaTrack PH</span>
                    </a>

                    <div class="hidden items-center gap-5 text-sm text-zinc-600 lg:flex dark:text-zinc-400">
                        <a href="{{ route('home') }}#workflow" class="transition-colors hover:text-zinc-900 dark:hover:text-zinc-100">Workflow</a>
                        <a href="{{ route('home') }}#pricing" class="transition-colors hover:text-zinc-900 dark:hover:text-zinc-100">Pricing</a>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <div class="hidden items-center gap-2 lg:flex">
                        @auth
                            <flux:button variant="primary" size="sm" :href="route('job-orders.index')">Open Workbench</flux:button>
                        @else
                            <flux:button variant="ghost" size="sm" :href="route('login')">Log in</flux:button>
                            <flux:button variant="primary" size="sm" :href="route('register')">Start Free Trial</flux:button>
                        @endauth
                    </div>

                    <button
                        type="button"
                        @click="mobileNavOpen = true"
                        aria-label="Open navigation menu"
                        :aria-expanded="mobileNavOpen.toString()"
                        class="inline-flex items-center justify-center rounded-md border border-zinc-200 p-1.5 text-zinc-700 transition-colors hover:bg-zinc-100 lg:hidden dark:border-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-900"
                    >
                        <flux:icon.bars-3 class="size-5" />
                    </button>
                </div>
            </nav>
        </header>

        {{-- Mobile & Tablet Side Navigation Drawer (Right) --}}
        <div
            x-show="mobileNavOpen"
            x-cloak
            class="fixed inset-0 z-50 flex justify-end lg:hidden"
            role="dialog"
            aria-modal="true"
            aria-label="Mobile navigation"
        >
            <div
                x-show="mobileNavOpen"
                x-transition:enter="transition-opacity ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="mobileNavOpen = false"
                class="fixed inset-0 bg-zinc-950/50"
            ></div>

            <aside
                x-show="mobileNavOpen"
                x-transition:enter="transition ease-out duration-200 transform"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transition ease-in duration-150 transform"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="relative flex h-full w-72 max-w-[85vw] flex-col justify-between border-l border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-950"
            >
                <div class="space-y-6">
                    <div class="flex items-center justify-between border-b border-zinc-200 pb-4 dark:border-zinc-800">
                        <span class="flex items-center gap-2 text-base font-bold tracking-tight">
                            <x-app-logo-icon class="size-7 rounded-sm" />
                            <span>GawaTrack PH</span>
                        </span>
                        <button
                            type="button"
                            @click="mobileNavOpen = false"
                            aria-label="Close navigation menu"
                            class="rounded-md border border-zinc-200 p-1 text-zinc-600 hover:bg-zinc-100 dark:border-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-900"
                        >
                            <flux:icon.x-mark class="size-5" />
                        </button>
                    </div>

                    <nav class="flex flex-col space-y-1 text-sm font-medium">
                        <a
                            href="{{ route('home') }}#workflow"
                            @click="mobileNavOpen = false"
                            class="rounded-md px-3 py-2 text-zinc-700 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-900 dark:hover:text-zinc-100"
                        >
                            Workflow
                        </a>
                        <a
                            href="{{ route('home') }}#pricing"
                            @click="mobileNavOpen = false"
                            class="rounded-md px-3 py-2 text-zinc-700 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-900 dark:hover:text-zinc-100"
                        >
                            Pricing
                        </a>
                        <a
                            href="{{ route('terms') }}"
                            @click="mobileNavOpen = false"
                            class="rounded-md px-3 py-2 text-zinc-700 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-900 dark:hover:text-zinc-100"
                        >
                            Terms
                        </a>
                        <a
                            href="{{ route('privacy') }}"
                            @click="mobileNavOpen = false"
                            class="rounded-md px-3 py-2 text-zinc-700 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-900 dark:hover:text-zinc-100"
                        >
                            Privacy
                        </a>
                    </nav>
                </div>

                <div class="space-y-2 border-t border-zinc-200 pt-4 dark:border-zinc-800">
                    @auth
                        <flux:button variant="primary" class="w-full" :href="route('job-orders.index')">Open Workbench</flux:button>
                    @else
                        <flux:button variant="outline" class="w-full" :href="route('login')">Log in</flux:button>
                        <flux:button variant="primary" class="w-full" :href="route('register')">Start Free Trial</flux:button>
                    @endauth
                </div>
            </aside>
        </div>

        <main>
            {{ $slot }}
        </main>

        <footer class="border-t border-zinc-200 dark:border-zinc-800">
            <div class="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-6 text-xs text-zinc-600 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:text-zinc-400">
                <div>GawaTrack by JMLahorra Software Development Services</div>

                <div class="flex flex-wrap items-center gap-4">
                    @guest
                        <a href="{{ route('login') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Log in</a>
                        <a href="{{ route('register') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Register</a>
                    @endguest
                    <a href="{{ route('terms') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Terms</a>
                    <a href="{{ route('privacy') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Privacy</a>
                </div>
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
