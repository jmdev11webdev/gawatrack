<?php

namespace App\Enums;

enum PhotoStage: string
{
    case Intake = 'intake';
    case Diagnostic = 'diagnostic';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Intake => 'Intake',
            self::Diagnostic => 'Diagnostic',
            self::Completed => 'Completed',
        };
    }
}
