<?php

use App\Enums\PlanTier;
use App\Models\User;
use Livewire\Livewire;

test('guests see login and register actions on the landing page', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Log in')
        ->assertSee('Start Free Trial')
        ->assertSee(route('register'), false)
        ->assertDontSee('Open Workbench');
});

test('authenticated users see the open workbench action', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Open Workbench')
        ->assertSee(route('job-orders.index'), false)
        ->assertDontSee('Start Free Trial');
});

test('pricing and limits render from the plan tier enum', function (): void {
    $response = $this->get(route('home'))
        ->assertOk()
        ->assertSee('Free Trial')
        ->assertSee('14 Days')
        ->assertSee('No card or QR Ph payment required to start');

    foreach (PlanTier::cases() as $tier) {
        $response->assertSee('₱'.number_format($tier->amountCents() / 100))
            ->assertSee($tier->shortName())
            ->assertSee("{$tier->maxBranches()} ".str('branch')->plural($tier->maxBranches()))
            ->assertSee("{$tier->maxTechnicians()} technician ".str('seat')->plural($tier->maxTechnicians()));
    }
});

test('terms and privacy pages are publicly reachable', function (): void {
    $this->get(route('terms'))->assertOk()->assertSee('Terms of Service');
    $this->get(route('privacy'))->assertOk()->assertSee('Privacy Policy');
});

test('homepage tracker form uppercases a valid code and redirects to the tracker', function (): void {
    Livewire::test('track-lookup')
        ->set('code', ' k7m2qx ')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('track.show', 'K7M2QX'));
});

test('homepage tracker form rejects invalid code formats', function (string $code): void {
    Livewire::test('track-lookup')
        ->set('code', $code)
        ->call('submit')
        ->assertHasErrors(['code'])
        ->assertNoRedirect();
})->with([
    'empty' => '',
    'too short' => 'AB23',
    'too long' => 'ABC2345',
    'ambiguous characters' => 'ABO1L2',
    'symbols' => 'AB-23!',
]);
