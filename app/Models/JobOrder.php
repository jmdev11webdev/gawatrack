<?php

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\ItemCategory;
use App\Enums\JobOrderStatus;
use App\Models\Scopes\OrganizationScope;
use Carbon\CarbonImmutable;
use Database\Factories\JobOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $branch_id
 * @property string $tracking_code
 * @property string $customer_name
 * @property string $customer_contact
 * @property ItemCategory $item_category
 * @property string $item_model
 * @property string|null $serial_or_plate
 * @property string $reported_issue
 * @property JobOrderStatus $status
 * @property int|null $estimated_amount_cents
 * @property CarbonImmutable|null $estimate_approved_at
 * @property int $warranty_days
 * @property CarbonImmutable|null $claimed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'organization_id',
    'branch_id',
    'tracking_code',
    'customer_name',
    'customer_contact',
    'item_category',
    'item_model',
    'serial_or_plate',
    'reported_issue',
    'status',
    'estimated_amount_cents',
    'estimate_approved_at',
    'warranty_days',
    'claimed_at',
])]
class JobOrder extends Model
{
    /** @use HasFactory<JobOrderFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_category' => ItemCategory::class,
            'status' => JobOrderStatus::class,
            'estimated_amount_cents' => 'integer',
            'estimate_approved_at' => 'immutable_datetime',
            'warranty_days' => 'integer',
            'claimed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<JobOrderLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(JobOrderLog::class)->orderBy('id');
    }

    /**
     * @return HasMany<JobOrderPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(JobOrderPhoto::class)->orderBy('id');
    }

    public static function findByTrackingCode(string $trackingCode): ?self
    {
        return static::withoutGlobalScope(OrganizationScope::class)
            ->where('tracking_code', strtoupper(trim($trackingCode)))
            ->first();
    }
}
