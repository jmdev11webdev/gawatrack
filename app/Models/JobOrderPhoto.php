<?php

namespace App\Models;

use App\Enums\PhotoStage;
use Carbon\CarbonImmutable;
use Database\Factories\JobOrderPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * @property int $id
 * @property int $job_order_id
 * @property PhotoStage $stage
 * @property string $storage_path
 * @property string|null $caption
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'job_order_id',
    'stage',
    'storage_path',
    'caption',
    'created_at',
])]
class JobOrderPhoto extends Model
{
    /** @use HasFactory<JobOrderPhotoFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => PhotoStage::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<JobOrder, $this>
     */
    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }

    public function signedUrl(?string $trackingCode = null, int $minutes = 10): string
    {
        $ttlMinutes = max(1, min($minutes, 10));
        $parameters = ['photo' => $this->id];

        if ($trackingCode !== null && $trackingCode !== '') {
            $parameters['tracking'] = strtoupper(trim($trackingCode));
        }

        return URL::temporarySignedRoute(
            'job-orders.photos.show',
            now()->addMinutes($ttlMinutes),
            $parameters,
        );
    }
}
