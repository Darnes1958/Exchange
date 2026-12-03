<?php

namespace App\Enums;

enum VisaCardStage: string
{
    case New = 'new';
    case Matching = 'matching';
    case Reserved = 'reserved';
    case Deposited = 'deposited';
    case Loaded = 'loaded';
    case Sold = 'sold';
    case Withdrawn = 'withdrawn';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'جديدة',
            self::Matching => 'المطابقة',
            self::Reserved => 'تم الحجز',
            self::Deposited => 'تم الإيداع',
            self::Loaded => 'معبأة',
            self::Sold => 'مباعة',
            self::Withdrawn => 'مسحوبة',
            self::Cancelled => 'ملغاة',
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Sold, self::Withdrawn, self::Cancelled], true);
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
