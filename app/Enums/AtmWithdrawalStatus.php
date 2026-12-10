<?php

namespace App\Enums;

enum AtmWithdrawalStatus: string
{
    case Open = 'open';
    case Partial = 'partial';
    case Settled = 'settled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'قائمة',
            self::Partial => 'جزئية',
            self::Settled => 'مُسوّاة',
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
