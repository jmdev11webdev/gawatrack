<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\JobOrderPhoto;
use App\Models\Organization;
use App\Models\SecurityAuditLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('cross-tenant idor attempts on job orders, stubs, and photos are blocked', function (): void {
    Storage::fake('local');

    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();

    $ownerA = User::factory()->forOrganization($orgA)->owner()->create();
    $ownerB = User::factory()->forOrganization($orgB)->owner()->create();

    $branchA = Branch::factory()->create(['organization_id' => $orgA->id]);
    $jobOrderA = JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
        'tracking_code' => 'IDOR23',
    ]);

    $path = UploadedFile::fake()->image('evidence.jpg')->store("gawatrack/{$orgA->id}/{$jobOrderA->id}", 'local');
    $photoA = JobOrderPhoto::create([
        'job_order_id' => $jobOrderA->id,
        'stage' => 'intake',
        'storage_path' => $path,
    ]);

    $tenantSignedUrl = $photoA->signedUrl();
    $publicSignedUrl = $photoA->signedUrl('IDOR23');

    // Unauthenticated access to tenant-only signed URL is forbidden
    $this->get($tenantSignedUrl)->assertForbidden();

    // Authenticated cross-tenant user cannot view stub or tenant-only signed photo
    $this->actingAs($ownerB);
    $this->get(route('job-orders.stub', $jobOrderA))->assertNotFound();
    $this->get($tenantSignedUrl)->assertForbidden();

    // Tampering with tracking query param breaks signature
    $this->get($publicSignedUrl.'X')->assertForbidden();

    // Owning tenant can view tenant-only signed URL
    $this->actingAs($ownerA);
    $this->get($tenantSignedUrl)->assertOk();
});

test('livewire locked properties prevent client-side state tampering and technicians are blocked from billing', function (): void {
    $org = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $org->id]);
    $owner = User::factory()->forOrganization($org)->owner()->create();
    $technician = User::factory()->forOrganization($org)->technician()->create();

    $jobOrder = JobOrder::factory()->create([
        'organization_id' => $org->id,
        'branch_id' => $branch->id,
        'tracking_code' => 'LOCK88',
    ]);

    $this->actingAs($owner);

    expect(fn () => Livewire::test('pages::job-orders.index')
        ->set('selectedJobOrderId', $jobOrder->id)
    )->toThrow(CannotUpdateLockedPropertyException::class);

    expect(fn () => Livewire::test('pages::billing.index')
        ->set('paymentIntentId', 'pi_tampered')
    )->toThrow(CannotUpdateLockedPropertyException::class);

    expect(fn () => Livewire::test('pages::track.show', ['trackingCode' => 'LOCK88'])
        ->set('trackingCode', 'OTHR99')
    )->toThrow(CannotUpdateLockedPropertyException::class);

    $this->actingAs($technician);
    $this->get(route('billing.index'))->assertForbidden();
    Livewire::test('pages::billing.index')->assertForbidden();
});

test('user role changes write append-only security audit logs', function (): void {
    $org = Organization::factory()->create();
    $owner = User::factory()->forOrganization($org)->owner()->create();
    $staff = User::factory()->forOrganization($org)->technician()->create();

    $this->actingAs($owner);

    $staff->update(['role' => UserRole::Owner]);

    $audit = SecurityAuditLog::query()
        ->where('event_type', 'user.role_changed')
        ->where('organization_id', $org->id)
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->actor_user_id)->toBe($owner->id)
        ->and($audit->context_json['from_role'])->toBe('technician')
        ->and($audit->context_json['to_role'])->toBe('owner');

    expect(fn () => $audit->update(['event_type' => 'tampered']))->toThrow(LogicException::class);
    expect(fn () => $audit->delete())->toThrow(LogicException::class);
});
