<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property int|null $actor_user_id
 * @property string $event_type
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed> $context_json
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'organization_id',
    'actor_user_id',
    'event_type',
    'ip_address',
    'user_agent',
    'context_json',
    'created_at',
])]
class SecurityAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Security audit logs are append-only and cannot be modified.');
        });

        static::deleting(function (): void {
            throw new LogicException('Security audit logs are append-only and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context_json' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
