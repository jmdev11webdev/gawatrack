<?php

namespace App\Actions;

use App\Enums\PhotoStage;
use App\Models\JobOrder;
use App\Models\JobOrderPhoto;
use App\Models\User;
use finfo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AttachJobOrderPhotoAction
{
    /**
     * @var array<int, array{mime: string, ext: string}>
     */
    private const ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_JPEG => ['mime' => 'image/jpeg', 'ext' => 'jpg'],
        IMAGETYPE_PNG => ['mime' => 'image/png', 'ext' => 'png'],
        IMAGETYPE_WEBP => ['mime' => 'image/webp', 'ext' => 'webp'],
    ];

    /**
     * Validate magic bytes, strip EXIF/GPS metadata, and store a job order photo privately.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(
        JobOrder $jobOrder,
        PhotoStage $stage,
        UploadedFile $photo,
        ?string $caption = null,
        ?User $actor = null,
    ): JobOrderPhoto {
        if ($actor !== null && ($actor->organization_id === null || $actor->organization_id !== $jobOrder->organization_id)) {
            throw new AuthorizationException('You are not authorized to attach photos to this job order.');
        }

        $validated = Validator::make([
            'photo' => $photo,
            'caption' => $caption,
        ], [
            'photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $rawBytes = file_get_contents($photo->getRealPath());

        if ($rawBytes === false || $rawBytes === '') {
            throw ValidationException::withMessages([
                'photo' => 'Uploaded image file could not be read.',
            ]);
        }

        $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->buffer($rawBytes);
        $imageInfo = @getimagesizefromstring($rawBytes);

        if (
            ! is_array($imageInfo)
            || ! array_key_exists($imageInfo[2], self::ALLOWED_IMAGE_TYPES)
            || $detectedMime !== self::ALLOWED_IMAGE_TYPES[$imageInfo[2]]['mime']
        ) {
            throw ValidationException::withMessages([
                'photo' => 'Only valid JPEG, PNG, or WEBP raster images are permitted.',
            ]);
        }

        $imageType = $imageInfo[2];
        $extension = self::ALLOWED_IMAGE_TYPES[$imageType]['ext'];
        $sanitizedBinary = $this->reencodeAndStripMetadata($rawBytes, $imageType);

        $disk = (string) config('filesystems.default', 'local');
        $storagePath = "gawatrack/{$jobOrder->organization_id}/{$jobOrder->id}/".Str::uuid().".{$extension}";

        $stored = Storage::disk($disk)->put($storagePath, $sanitizedBinary, [
            'visibility' => 'private',
        ]);

        if (! $stored) {
            throw new RuntimeException('Failed to store job order photo.');
        }

        return JobOrderPhoto::create([
            'job_order_id' => $jobOrder->id,
            'stage' => $stage,
            'storage_path' => $storagePath,
            'caption' => $validated['caption'] ?? null,
        ]);
    }

    private function reencodeAndStripMetadata(string $rawBytes, int $imageType): string
    {
        $gdImage = @imagecreatefromstring($rawBytes);

        if ($gdImage === false) {
            throw ValidationException::withMessages([
                'photo' => 'Uploaded image payload failed raster decoding.',
            ]);
        }

        ob_start();

        $encoded = match ($imageType) {
            IMAGETYPE_JPEG => imagejpeg($gdImage, null, 88),
            IMAGETYPE_PNG => (function () use ($gdImage): bool {
                imagealphablending($gdImage, false);
                imagesavealpha($gdImage, true);

                return imagepng($gdImage, null, 6);
            })(),
            IMAGETYPE_WEBP => imagewebp($gdImage, null, 85),
            default => false,
        };

        $cleanBytes = ob_get_clean();
        imagedestroy($gdImage);

        if (! $encoded || ! is_string($cleanBytes) || $cleanBytes === '') {
            throw new RuntimeException('Failed to sanitize uploaded image.');
        }

        return $cleanBytes;
    }
}
