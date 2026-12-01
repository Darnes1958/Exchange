<?php

namespace App\Services;

use App\Models\BankAccountBalance;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\CustomerBalance;
use App\Models\ExternalAccountBalance;
use App\Models\ExternalOfficeBalance;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\TransferOffice;
use Illuminate\Support\Facades\Schema;

class BalanceReport
{
    /**
     * @return list<array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}>
     */
    public static function sections(): array
    {
        $sections = [
            self::mainVaults(),
            self::cashierVaults(),
            self::customers(),
            self::bankAccounts(),
            self::externalAccounts(),
            self::transferOffices(),
            self::externalOffices(),
        ];

        return array_values(array_filter($sections));
    }

    /**
     * @param  list<array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}>  $sections
     * @return list<array{currency: string, currency_id: int, opening: float, current: float}>
     */
    public static function totals(array $sections): array
    {
        $buckets = [];

        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                $key = $row['currency_id'].'|'.$row['currency'];

                if (! isset($buckets[$key])) {
                    $buckets[$key] = [
                        'currency' => $row['currency'],
                        'currency_id' => $row['currency_id'],
                        'opening' => 0.0,
                        'current' => 0.0,
                    ];
                }

                $buckets[$key]['opening'] = round($buckets[$key]['opening'] + $row['opening'], 3);
                $buckets[$key]['current'] = round($buckets[$key]['current'] + $row['current'], 3);
            }
        }

        $totals = array_values($buckets);
        usort($totals, fn (array $left, array $right): int => $left['currency_id'] <=> $right['currency_id']);

        return $totals;
    }

    /**
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}|null
     */
    private static function mainVaults(): ?array
    {
        if (! self::hasTable('main_vault_balances')) {
            return null;
        }

        $rows = MainVaultBalance::query()
            ->with(['mainVault', 'currency'])
            ->get()
            ->map(fn (MainVaultBalance $balance): array => self::row(
                $balance->mainVault?->name ?: '—',
                $balance->currency,
                $balance->opening_balance,
                $balance->current_balance,
            ))
            ->all();

        return self::section('الخزينة الرئيسية', self::sort($rows));
    }

    /**
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}|null
     */
    private static function cashierVaults(): ?array
    {
        if (! self::hasTable('cashier_vault_balances')) {
            return null;
        }

        $rows = CashierVaultBalance::query()
            ->with(['cashierVault', 'currency'])
            ->get()
            ->map(fn (CashierVaultBalance $balance): array => self::row(
                $balance->cashierVault?->name ?: '—',
                $balance->currency,
                0,
                $balance->current_balance,
            ))
            ->all();

        return self::section(
            'خزائن الصرافين',
            self::sort($rows),
            'عهدة الصراف ليس لها رصيد منقول، والرصيد هو الموجود في العهدة الآن.',
        );
    }

    /**
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}|null
     */
    private static function customers(): ?array
    {
        if (! self::hasTable('customer_balances')) {
            return null;
        }

        $rows = CustomerBalance::query()
            ->with(['customer', 'currency'])
            ->get()
            ->map(fn (CustomerBalance $balance): array => self::row(
                $balance->customer?->name ?: '—',
                $balance->currency,
                $balance->opening_balance,
                $balance->current_balance,
            ))
            ->all();

        return self::section('الزبائن', self::sort($rows));
    }

    /**
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}|null
     */
    private static function bankAccounts(): ?array
    {
        if (! self::hasTable('bank_account_balances')) {
            return null;
        }

        $rows = BankAccountBalance::query()
            ->with(['account.bankBranch.bank', 'currency'])
            ->get()
            ->map(fn (BankAccountBalance $balance): array => self::row(
                $balance->account?->label() ?: '—',
                $balance->currency,
                $balance->opening_balance,
                $balance->current_balance,
            ))
            ->all();

        return self::section('الحسابات المصرفية', self::sort($rows));
    }

    /**
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}|null
     */
    private static function externalAccounts(): ?array
    {
        if (! self::hasTable('external_account_balances')) {
            return null;
        }

        $rows = ExternalAccountBalance::query()
            ->with(['account', 'currency'])
            ->get()
            ->map(fn (ExternalAccountBalance $balance): array => self::row(
                $balance->account?->name ?: '—',
                $balance->currency,
                $balance->opening_balance,
                $balance->current_balance,
            ))
            ->all();

        return self::section('الحسابات الخارجية', self::sort($rows));
    }

    /**
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}|null
     */
    private static function transferOffices(): ?array
    {
        if (! self::hasTable('transfer_offices')) {
            return null;
        }

        $lyd = Currency::query()->where('code', 'LYD')->first();

        $rows = TransferOffice::query()
            ->orderBy('name')
            ->get()
            ->map(fn (TransferOffice $office): array => self::row(
                $office->name,
                $lyd,
                $office->opening_balance,
                $office->balance,
            ))
            ->all();

        return self::section('المكاتب الداخلية', $rows);
    }

    /**
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}|null
     */
    private static function externalOffices(): ?array
    {
        if (! self::hasTable('external_office_balances')) {
            return null;
        }

        $rows = ExternalOfficeBalance::query()
            ->with(['office', 'currency'])
            ->get()
            ->map(fn (ExternalOfficeBalance $balance): array => self::row(
                $balance->office?->name ?: '—',
                $balance->currency,
                $balance->opening_balance,
                $balance->balance,
            ))
            ->all();

        return self::section('المكاتب الخارجية', self::sort($rows));
    }

    /**
     * @param  list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>  $rows
     * @return array{title: string, note: string|null, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>}
     */
    private static function section(string $title, array $rows, ?string $note = null): array
    {
        return [
            'title' => $title,
            'note' => $note,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{name: string, currency: string, currency_id: int, opening: float, current: float}
     */
    private static function row(string $name, ?Currency $currency, mixed $opening, mixed $current): array
    {
        return [
            'name' => $name,
            'currency' => $currency instanceof Currency ? trim($currency->code.' — '.$currency->name) : '—',
            'currency_id' => $currency instanceof Currency ? (int) $currency->id : 0,
            'opening' => round((float) $opening, 3),
            'current' => round((float) $current, 3),
        ];
    }

    /**
     * @param  list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>  $rows
     * @return list<array{name: string, currency: string, currency_id: int, opening: float, current: float}>
     */
    private static function sort(array $rows): array
    {
        usort($rows, fn (array $left, array $right): int => [$left['name'], $left['currency_id']] <=> [$right['name'], $right['currency_id']]);

        return $rows;
    }

    private static function hasTable(string $table): bool
    {
        $connection = (new MainVault)->getConnectionName();

        if (is_string($connection) && $connection !== '') {
            return Schema::connection($connection)->hasTable($table);
        }

        return Schema::hasTable($table);
    }
}
