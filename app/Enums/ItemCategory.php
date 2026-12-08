<?php

namespace App\Enums;

enum ItemCategory: string
{
    case Phone = 'phone';
    case Laptop = 'laptop';
    case Appliance = 'appliance';
    case Vehicle = 'vehicle';

    public function label(): string
    {
        return match ($this) {
            self::Phone => 'Phone',
            self::Laptop => 'Laptop',
            self::Appliance => 'Appliance',
            self::Vehicle => 'Vehicle',
        };
    }
}
