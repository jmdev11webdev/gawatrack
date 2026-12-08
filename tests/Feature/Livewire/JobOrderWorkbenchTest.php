<?php

use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Enums\PhotoStage;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('workbench lists only authenticated organization job orders and supports search and status filters', function (): void {
    $orgA = Organization::factory()->create(['name' => 'Alpha Tech Repair']);
    $orgB = Organization::factory()->create(['name' => 'Beta Gadget Clinic']);

    $ownerA = User::factory()->forOrganization($orgA)->owner()->create();
    $branchA = Branch::factory()->create(['organization_id' => $orgA->id, 'name' => 'Cubao Branch']);
    $branchB = Branch::factory()->create(['organization_id' => $orgB->id]);

    JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
        'tracking_code' => 'ALPH23',
        'customer_name' => 'Clarissa Bautista',
        'item_model' => 'iPhone 14 Pro',
        'serial_or_plate' => 'SN-ALPHA-99',
        'status' => JobOrderStatus::Diagnosing,
    ]);

    JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
        'tracking_code' => 'ALPH88',
        'customer_name' => 'Paolo Navarro',
        'item_model' => 'ThinkPad T14',
        'serial_or_plate' => 'SN-LENOVO-44',
        'status' => JobOrderStatus::ReadyPickup,
    ]);

    JobOrder::factory()->create([
        'organization_id' => $orgB->id,
        'branch_id' => $branchB->id,
        'tracking_code' => 'BETA55',
        'customer_name' => 'Hidden Tenant Customer',
        'item_model' => 'Secret Device',
        'serial_or_plate' => 'SN-SECRET-01',
    ]);

    $this->get(route('job-orders.index'))->assertRedirect(route('login'));

    $this->actingAs($ownerA);

    $this->get(route('job-orders.index'))
        ->assertOk()
        ->assertSee('ALPH23')
        ->assertSee('ALPH88')
        ->assertDontSee('BETA55')
        ->assertDontSee('Hidden Tenant Customer');

    Livewire::test('pages::job-orders.index')
        ->call('setStatusFilter', JobOrderStatus::ReadyPickup->value)
        ->assertSee('ALPH88')
        ->assertDontSee('ALPH23')
        ->call('setStatusFilter', 'all')
        ->set('search', 'SN-ALPHA-99')
        ->assertSee('Clarissa Bautista')
        ->assertDontSee('Paolo Navarro')
        ->set('search', 'ThinkPad')
        ->assertSee('ALPH88')
        ->assertDontSee('ALPH23');
});

test('workbench creates a job order, transitions status, and attaches signed photos', function (): void {
    Storage::fake('local');

    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);
    $owner = User::factory()->forOrganization($organization)->owner()->create();

    $this->actingAs($owner);

    Livewire::test('pages::job-orders.index')
        ->set('branchId', $branch->id)
        ->set('customerName', 'Teresita Aquino')
        ->set('customerContact', '+63 917 555 2020')
        ->set('itemCategory', ItemCategory::Appliance->value)
        ->set('itemModel', 'Carrier Inverter PCB')
        ->set('serialOrPlate', 'CAR-2026-01')
        ->set('reportedIssue', 'E5 communication error.')
        ->set('estimatedAmount', '2800.00')
        ->set('warrantyDays', 45)
        ->set('initialPublicNote', 'Checked in at Pasig branch.')
        ->set('initialInternalNote', 'Inspect optocoupler U3.')
        ->call('createJobOrder')
        ->assertHasNoErrors();

    $jobOrder = JobOrder::query()->where('customer_name', 'Teresita Aquino')->firstOrFail();

    expect($jobOrder->estimated_amount_cents)->toBe(280000)
        ->and($jobOrder->warranty_days)->toBe(45)
        ->and($jobOrder->status)->toBe(JobOrderStatus::Diagnosing);

    $image = UploadedFile::fake()->image('pcb.jpg', 640, 480);

    Livewire::test('pages::job-orders.index')
        ->call('inspectJobOrder', $jobOrder->id)
        ->set('nextStatus', JobOrderStatus::AwaitingApproval->value)
        ->set('transitionEstimatedAmount', '3250.50')
        ->set('transitionPublicNote', 'Optocoupler and thermistor replacement quoted.')
        ->set('transitionInternalNote', 'Stock available in Pasig drawer 2.')
        ->call('transitionStatus')
        ->assertHasNoErrors()
        ->set('photoStage', PhotoStage::Diagnostic->value)
        ->set('photoCaption', 'Burn mark near surge thermistor')
        ->set('photoUpload', $image)
        ->call('attachPhoto')
        ->assertHasNoErrors();

    $jobOrder->refresh();
    $photo = $jobOrder->photos()->firstOrFail();

    expect($jobOrder->status)->toBe(JobOrderStatus::AwaitingApproval)
        ->and($jobOrder->estimated_amount_cents)->toBe(325050)
        ->and($jobOrder->logs()->count())->toBe(2);

    Storage::disk('local')->assertExists($photo->storage_path);

    $this->get($photo->signedUrl())->assertOk();
    $this->get(route('job-orders.photos.show', $photo))->assertForbidden();
});

test('thermal claim stub renders scannable qr code for own org and returns 404 for cross-org order', function (): void {
    $orgA = Organization::factory()->create([
        'name' => 'Kuya Jun Repair',
        'contact_viber_or_phone' => '+63 917 555 0142',
    ]);
    $orgB = Organization::factory()->create();

    $ownerA = User::factory()->forOrganization($orgA)->owner()->create();
    $branchA = Branch::factory()->create(['organization_id' => $orgA->id, 'name' => 'Cubao Branch']);
    $branchB = Branch::factory()->create(['organization_id' => $orgB->id]);

    $jobOrderA = JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
        'tracking_code' => 'STUB29',
        'item_model' => 'iPhone 13 Pro',
        'warranty_days' => 30,
    ]);

    $jobOrderB = JobOrder::factory()->create([
        'organization_id' => $orgB->id,
        'branch_id' => $branchB->id,
        'tracking_code' => 'OTHR77',
    ]);

    $this->actingAs($ownerA);

    $this->get(route('job-orders.stub', $jobOrderA))
        ->assertOk()
        ->assertSee('Kuya Jun Repair')
        ->assertSee('STUB29')
        ->assertSee('30 days')
        ->assertSee('<svg', false)
        ->assertSee('/track/STUB29');

    $this->get(route('job-orders.stub', $jobOrderB))
        ->assertNotFound();
});
