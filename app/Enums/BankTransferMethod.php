<?php

namespace App\Enums;

enum BankTransferMethod: string
{
    case Check = 'check';
    case Electronic = 'electronic';

    public function label(): string
    {
        return match ($this) {
            self::Check => 'صك',
            self::Electronic => 'تحويل إلكتروني',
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
