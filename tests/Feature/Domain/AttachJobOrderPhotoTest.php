<?php

use App\Actions\AttachJobOrderPhotoAction;
use App\Enums\PhotoStage;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

test('attaches validated photo under private org and job order directory', function (): void {
    Storage::fake('local');

    $organization = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $organization->id]);
    $technician = User::factory()->forOrganization($organization)->technician()->create();
    $jobOrder = JobOrder::factory()->create([
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
    ]);

    $file = UploadedFile::fake()->image('intake.jpg', 800, 600);

    $photo = app(AttachJobOrderPhotoAction::class)->handle(
        $jobOrder,
        PhotoStage::Intake,
        $file,
        'Cracked glass on lower right bezel.',
        $technician,
    );

    expect($photo->stage)->toBe(PhotoStage::Intake)
        ->and($photo->storage_path)->toStartWith("gawatrack/{$organization->id}/{$jobOrder->id}/")
        ->and($photo->caption)->toBe('Cracked glass on lower right bezel.');

    Storage::disk('local')->assertExists($photo->storage_path);
});

test('rejects non-image uploads and cross-organization actors', function (): void {
    Storage::fake('local');

    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();
    $branchA = Branch::factory()->create(['organization_id' => $orgA->id]);
    $ownerA = User::factory()->forOrganization($orgA)->owner()->create();
    $outsider = User::factory()->forOrganization($orgB)->owner()->create();
    $jobOrderA = JobOrder::factory()->create([
        'organization_id' => $orgA->id,
        'branch_id' => $branchA->id,
    ]);

    $pdf = UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf');

    expect(fn () => app(AttachJobOrderPhotoAction::class)->handle(
        $jobOrderA,
        PhotoStage::Diagnostic,
        $pdf,
        null,
        $ownerA,
    ))->toThrow(ValidationException::class);

    $image = UploadedFile::fake()->image('board.png');

    expect(fn () => app(AttachJobOrderPhotoAction::class)->handle(
        $jobOrderA,
        PhotoStage::Diagnostic,
        $image,
        null,
        $outsider,
    ))->toThrow(AuthorizationException::class);
});
