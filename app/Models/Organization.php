<?php

namespace App\Models;

use App\Enums\PlanTier;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Scopes\OrganizationScope;
use Carbon\CarbonImmutable;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $contact_viber_or_phone
 * @property PlanTier $plan_tier
 * @property SubscriptionStatus $license_status
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'name',
    'slug',
    'contact_viber_or_phone',
    'plan_tier',
    'license_status',
    'trial_ends_at',
])]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan_tier' => PlanTier::class,
            'license_status' => SubscriptionStatus::class,
            'trial_ends_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * @return HasMany<JobOrder, $this>
     */
    public function jobOrders(): HasMany
    {
        return $this->hasMany(JobOrder::class);
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * @return HasMany<PaymentEvent, $this>
     */
    public function paymentEvents(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function hasActiveSubscription(): bool
    {
        if ($this->license_status === SubscriptionStatus::Trialing) {
            return $this->trial_ends_at === null || $this->trial_ends_at->isFuture();
        }

        return $this->license_status->allowsWriteAccess();
    }

    public function canAddBranch(): bool
    {
        $branchCount = $this->branches()
            ->withoutGlobalScope(OrganizationScope::class)
            ->count();

        return $branchCount < $this->plan_tier->maxBranches();
    }

    public function canAddTechnician(): bool
    {
        $technicianCount = $this->users()
            ->where('role', UserRole::Technician->value)
            ->count();

        return $technicianCount < $this->plan_tier->maxTechnicians();
    }
}
