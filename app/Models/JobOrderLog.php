<?php

namespace App\Models;

use App\Enums\JobOrderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\JobOrderLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $job_order_id
 * @property int|null $user_id
 * @property JobOrderStatus|null $from_status
 * @property JobOrderStatus $to_status
 * @property string|null $public_note
 * @property string|null $internal_note
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'job_order_id',
    'user_id',
    'from_status',
    'to_status',
    'public_note',
    'internal_note',
    'created_at',
])]
class JobOrderLog extends Model
{
    /** @use HasFactory<JobOrderLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => JobOrderStatus::class,
            'to_status' => JobOrderStatus::class,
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
