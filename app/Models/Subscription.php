<?php

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use App\Enums\BillingMethod;
use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $organization_id
 * @property PlanTier $plan_tier
 * @property SubscriptionStatus $status
 * @property BillingMethod|null $payment_method
 * @property string|null $paymongo_customer_id
 * @property string|null $paymongo_mandate_id
 * @property CarbonImmutable|null $current_period_ends_at
 * @property CarbonImmutable|null $grace_period_ends_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'organization_id',
    'plan_tier',
    'status',
    'payment_method',
    'paymongo_customer_id',
    'paymongo_mandate_id',
    'current_period_ends_at',
    'grace_period_ends_at',
])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan_tier' => PlanTier::class,
            'status' => SubscriptionStatus::class,
            'payment_method' => BillingMethod::class,
            'current_period_ends_at' => 'immutable_datetime',
            'grace_period_ends_at' => 'immutable_datetime',
        ];
    }
}
