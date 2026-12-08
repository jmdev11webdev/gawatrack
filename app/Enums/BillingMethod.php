<?php

namespace App\Enums;

enum BillingMethod: string
{
    case Qrph = 'qrph';
    case BpiAutoDebit = 'bpi_auto_debit';

    public function label(): string
    {
        return match ($this) {
            self::Qrph => 'QRPh',
            self::BpiAutoDebit => 'BPI Auto-Debit',
        };
    }
}
