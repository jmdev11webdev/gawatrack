<?php

use App\Enums\JobOrderStatus;
use App\Enums\PhotoStage;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\JobOrderLog;
use App\Models\JobOrderPhoto;
use App\Models\Organization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('public tracker displays public timeline and photos while hiding internal notes', function (): void {
    Storage::fake('local');

    $organization = Organization::factory()->create([
        'name' => 'Mabuhay Appliance & Auto Works',
        'contact_viber_or_phone' => '+63 927 310 9981',
    ]);
    $branch = Branch::factory()->create([
        'organization_id' => $organization->id,
        'name' => 'Pasig Kapasigan',
    ]);

    $jobOrder = JobOrder::factory()->awaitingApproval(450000)->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
        'tracking_code' => 'TRK89P',
        'item_model' => 'MacBook Air M1',
    ]);

    JobOrderLog::create([
        'job_order_id' => $jobOrder->id,
        'user_id' => null,
        'from_status' => JobOrderStatus::Diagnosing,
        'to_status' => JobOrderStatus::AwaitingApproval,
        'public_note' => 'Replaced power IC estimate ready for review.',
        'internal_note' => 'CONFIDENTIAL_TECH_MARGIN_NOTE_DO_NOT_LEAK',
    ]);

    $storedPath = UploadedFile::fake()
        ->image('board.jpg')
        ->store("gawatrack/{$organization->id}/{$jobOrder->id}", 'local');

    $photo = JobOrderPhoto::create([
        'job_order_id' => $jobOrder->id,
        'stage' => PhotoStage::Diagnostic,
        'storage_path' => $storedPath,
        'caption' => 'Logic board inspection',
    ]);

    $response = $this->get(route('track.show', 'trk89p'));

    $response->assertOk()
        ->assertSee('Mabuhay Appliance & Auto Works')
        ->assertSee('+63 927 310 9981')
        ->assertSee('TRK89P')
        ->assertSee('4,500.00')
        ->assertSee('Approve Repair Estimate')
        ->assertSee('Payment is settled directly at the shop upon pickup.')
        ->assertSee('Replaced power IC estimate ready for review.')
        ->assertSee('Logic board inspection')
        ->assertSee("job-orders/photos/{$photo->id}", false)
        ->assertDontSee('CONFIDENTIAL_TECH_MARGIN_NOTE_DO_NOT_LEAK');

    Livewire::test('pages::track.show', ['trackingCode' => 'TRK89P'])
        ->assertDontSee('CONFIDENTIAL_TECH_MARGIN_NOTE_DO_NOT_LEAK')
        ->call('approveEstimate')
        ->assertHasNoErrors();

    $jobOrder->refresh();

    expect($jobOrder->status)->toBe(JobOrderStatus::Repairing)
        ->and($jobOrder->estimate_approved_at)->not->toBeNull()
        ->and($jobOrder->logs()->count())->toBe(2);
});

test('public tracker returns 404 for unknown tracking code', function (): void {
    $this->get(route('track.show', 'NOPE99'))
        ->assertNotFound();
});
