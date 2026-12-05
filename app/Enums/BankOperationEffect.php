<?php

namespace App\Enums;

enum BankOperationEffect: string
{
    case In = 'in';
    case Out = 'out';

    public function label(): string
    {
        return match ($this) {
            self::In => 'يزيد الرصيد',
            self::Out => 'ينقص الرصيد',
        };
    }

    public function adds(): bool
    {
        return $this === self::In;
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
