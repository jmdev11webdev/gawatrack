<?php

namespace App\Enums;

enum PlanTier: string
{
    case Solo499 = 'solo_499';
    case Shop1199 = 'shop_1199';

    public function label(): string
    {
        return match ($this) {
            self::Solo499 => 'Solo (₱499/mo)',
            self::Shop1199 => 'Shop (₱1,199/mo)',
        };
    }

    public function shortName(): string
    {
        return match ($this) {
            self::Solo499 => 'Solo',
            self::Shop1199 => 'Shop',
        };
    }

    public function amountCents(): int
    {
        return match ($this) {
            self::Solo499 => 49900,
            self::Shop1199 => 119900,
        };
    }

    public function maxBranches(): int
    {
        return match ($this) {
            self::Solo499 => 1,
            self::Shop1199 => 3,
        };
    }

    public function maxTechnicians(): int
    {
        return match ($this) {
            self::Solo499 => 1,
            self::Shop1199 => 6,
        };
    }
}
