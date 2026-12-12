<?php

namespace App\Enums;

use App\Models\AtmMachine;

enum AtmAssigneeType: string
{
    case Branch = 'branch';
    case ExternalOffice = 'external_office';
    case Customer = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::Branch => 'فرعنا',
            self::ExternalOffice => 'مكتب خارجي',
            self::Customer => 'زبون عام',
        };
    }

    public function settlesByCash(): bool
    {
        return $this === self::Branch || $this === self::Customer;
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

    /**
     * خيارات المستفيد حسب ربط الماكينة بمكتب خارجي.
     *
     * @return array<string, string>
     */
    public static function optionsForMachine(?AtmMachine $machine): array
    {
        if ($machine instanceof AtmMachine && $machine->forcesExternalOffice()) {
            return [
                self::ExternalOffice->value => self::ExternalOffice->label(),
            ];
        }

        return [
            self::Branch->value => self::Branch->label(),
        ];
    }
}
