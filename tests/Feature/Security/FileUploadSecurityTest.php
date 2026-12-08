<?php

use App\Actions\AttachJobOrderPhotoAction;
use App\Enums\PhotoStage;
use App\Models\Branch;
use App\Models\JobOrder;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

test('malicious disguised svg, php payloads, and oversized files are rejected on photo upload', function (): void {
    Storage::fake('local');

    $org = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $org->id]);
    $owner = User::factory()->forOrganization($org)->owner()->create();
    $jobOrder = JobOrder::factory()->create([
        'organization_id' => $org->id,
        'branch_id' => $branch->id,
    ]);

    $action = app(AttachJobOrderPhotoAction::class);

    $spoofedSvg = UploadedFile::fake()->createWithContent(
        'exploit.jpg',
        '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
    );

    expect(fn () => $action->handle($jobOrder, PhotoStage::Intake, $spoofedSvg, null, $owner))
        ->toThrow(ValidationException::class);

    $spoofedPhp = UploadedFile::fake()->createWithContent(
        'shell.png',
        '<?php echo system($_GET["cmd"]); ?>',
    );

    expect(fn () => $action->handle($jobOrder, PhotoStage::Diagnostic, $spoofedPhp, null, $owner))
        ->toThrow(ValidationException::class);

    $oversized = UploadedFile::fake()->create('huge.jpg', 6000, 'image/jpeg');

    expect(fn () => $action->handle($jobOrder, PhotoStage::Completed, $oversized, null, $owner))
        ->toThrow(ValidationException::class);
});

test('valid image upload uses uuid filename, private visibility, and signed url capped at 10 minutes', function (): void {
    Storage::fake('local');

    $org = Organization::factory()->create();
    $branch = Branch::factory()->create(['organization_id' => $org->id]);
    $owner = User::factory()->forOrganization($org)->owner()->create();
    $jobOrder = JobOrder::factory()->create([
        'organization_id' => $org->id,
        'branch_id' => $branch->id,
    ]);

    $photo = app(AttachJobOrderPhotoAction::class)->handle(
        $jobOrder,
        PhotoStage::Diagnostic,
        UploadedFile::fake()->image('original-name-leak.jpg', 320, 240),
        'Cleaned image',
        $owner,
    );

    expect($photo->storage_path)->not->toContain('original-name-leak')
        ->and($photo->storage_path)->toMatch("/^gawatrack\/{$org->id}\/{$jobOrder->id}\/[0-9a-f-]{36}\.jpg$/")
        ->and(config('filesystems.disks.s3.visibility'))->toBe('private');

    Storage::disk('local')->assertExists($photo->storage_path);

    $signedUrl = $photo->signedUrl(minutes: 60);
    parse_str((string) parse_url($signedUrl, PHP_URL_QUERY), $query);

    expect((int) $query['expires'])->toBeLessThanOrEqual(now()->addMinutes(10)->getTimestamp() + 2);
});
