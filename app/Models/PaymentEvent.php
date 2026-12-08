<?php

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $organization_id
 * @property string $paymongo_event_id
 * @property string $event_type
 * @property int|null $amount_cents
 * @property array<string, mixed> $payload_json
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'organization_id',
    'paymongo_event_id',
    'event_type',
    'amount_cents',
    'payload_json',
    'processed_at',
])]
class PaymentEvent extends Model
{
    /** @use HasFactory<PaymentEventFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'payload_json' => 'array',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
