<?php

namespace App\Enums;

enum UserRole: string
{
    case Owner = 'owner';
    case Technician = 'technician';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Technician => 'Technician',
        };
    }
}
