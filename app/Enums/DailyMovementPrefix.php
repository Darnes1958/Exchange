<?php

namespace App\Enums;

enum DailyMovementPrefix: string
{
    case Cashier = 'C';
    case Manager = 'M';

    public function label(): string
    {
        return match ($this) {
            self::Cashier => 'صراف',
            self::Manager => 'مدير',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
