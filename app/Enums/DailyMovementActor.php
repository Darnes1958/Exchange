<?php

namespace App\Enums;

enum DailyMovementActor: string
{
    case Cashier = 'cashier';
    case Manager = 'manager';

    public function label(): string
    {
        return match ($this) {
            self::Cashier => 'صراف',
            self::Manager => 'مدير',
        };
    }
}
