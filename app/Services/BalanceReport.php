<?php

namespace App\Services;

use App\Models\AtmBankAccountBalance;
use App\Models\AtmMachine;
use App\Models\BankAccountBalance;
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
    public static function sections(bool $includeZeroBalances = false): array
    {
        $costs = self::vaultCosts();
        $sections = [
            self::mainVaults($costs),
            self::customers($costs),
            self::bankAccounts($costs),
            self::atmBankAccounts($costs),
            self::atmMachines($costs),
            self::externalAccounts($costs),
            self::transferOffices($costs),
            self::externalOffices($costs),
        ];

        $sections = array_values(array_filter($sections));

        if ($includeZeroBalances) {
            return $sections;
        }

        return array_map(
            fn (array $section): array => self::section(
                $section['title'],
                array_values(array_filter(
                    $section['rows'],
                    fn (array $row): bool => abs((float) $row['current']) >= 0.0005,
                )),
                $section['note'],
            ),
            $sections,
        );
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
     * @param  list<array{title: string, note: string|null, lyd_total: float, rows: list<array{lyd: float|null}>}>  $sections
     */
    public static function capital(array $sections): float
    {
        $capital = 0.0;

        foreach ($sections as $section) {
            $capital = round($capital + (float) ($section['lyd_total'] ?? 0), 3);
        }

        return $capital;
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function mainVaults(array $costs): ?array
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
                $balance->cost_price,
                $costs,
            ))
            ->all();

        return self::section('الخزينة الرئيسية', self::sort($rows));
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function customers(array $costs): ?array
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
                null,
                $costs,
            ))
            ->all();

        return self::section('الزبائن', self::sort($rows));
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function bankAccounts(array $costs): ?array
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
                null,
                $costs,
            ))
            ->all();

        return self::section('الحسابات المصرفية', self::sort($rows));
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function atmBankAccounts(array $costs): ?array
    {
        if (! self::hasTable('atm_bank_account_balances')) {
            return null;
        }

        $rows = AtmBankAccountBalance::query()
            ->with(['account.bankBranch.bank', 'currency'])
            ->get()
            ->map(fn (AtmBankAccountBalance $balance): array => self::row(
                $balance->account?->label() ?: '—',
                $balance->currency,
                $balance->opening_balance,
                $balance->current_balance,
                $balance->cost_price,
                $costs,
            ))
            ->all();

        return self::section('حسابات مصرفية (ماكينات)', self::sort($rows));
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function atmMachines(array $costs): ?array
    {
        if (! self::hasTable('atm_machines') || ! self::hasAtmMachineBalanceColumn()) {
            return null;
        }

        $usd = Currency::query()->where('code', 'USD')->first();

        $rows = AtmMachine::query()
            ->orderBy('name')
            ->get()
            ->map(fn (AtmMachine $machine): array => self::row(
                $machine->name,
                $usd,
                0,
                $machine->current_balance,
                null,
                $costs,
            ))
            ->all();

        return self::section(
            'ماكينات السحب',
            self::sort($rows),
            'رصيد الماكينة بالدولار = صافي السحوبات بعد العمولات ناقص ما صُرف كاشاً.',
        );
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function externalAccounts(array $costs): ?array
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
                $balance->cost_price,
                $costs,
            ))
            ->all();

        return self::section('الحسابات الخارجية', self::sort($rows));
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function transferOffices(array $costs): ?array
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
                null,
                $costs,
            ))
            ->all();

        return self::section('المكاتب الداخلية', $rows);
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function externalOffices(array $costs): ?array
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
                $balance->cost_price,
                $costs,
            ))
            ->all();

        return self::section('المكاتب الخارجية', self::sort($rows));
    }

    /**
     * @param  list<array{name: string, currency: string, currency_id: int, opening: float, current: float, price: float|null, lyd: float|null}>  $rows
     * @return array{title: string, note: string|null, lyd_total: float, rows: list<array{name: string, currency: string, currency_id: int, opening: float, current: float, price: float|null, lyd: float|null}>}
     */
    private static function section(string $title, array $rows, ?string $note = null): array
    {
        $lydTotal = 0.0;

        foreach ($rows as $row) {
            $lydTotal = round($lydTotal + (float) ($row['lyd'] ?? 0), 3);
        }

        return [
            'title' => $title,
            'note' => $note,
            'rows' => $rows,
            'lyd_total' => $lydTotal,
        ];
    }

    /**
     * @param  array<int, float>  $costs
     * @return array{name: string, currency: string, currency_id: int, opening: float, current: float, price: float|null, lyd: float|null}
     */
    private static function row(string $name, ?Currency $currency, mixed $opening, mixed $current, mixed $ownCost, array $costs): array
    {
        $currentBalance = round((float) $current, 3);
        $price = self::price($currency, $ownCost, $costs);

        return [
            'name' => $name,
            'currency' => $currency instanceof Currency ? trim($currency->code.' — '.$currency->name) : '—',
            'currency_id' => $currency instanceof Currency ? (int) $currency->id : 0,
            'opening' => round((float) $opening, 3),
            'current' => $currentBalance,
            'price' => $price,
            'lyd' => $price === null ? null : round($currentBalance * $price, 3),
        ];
    }

    /**
     * @param  array<int, float>  $costs
     */
    private static function price(?Currency $currency, mixed $ownCost, array $costs): ?float
    {
        if ($currency instanceof Currency && $currency->isLibyanDinar()) {
            return 1.0;
        }

        if ($ownCost !== null && $ownCost !== '' && (float) $ownCost > 0) {
            return round((float) $ownCost, 6);
        }

        if ($currency instanceof Currency && isset($costs[(int) $currency->id])) {
            return $costs[(int) $currency->id];
        }

        return null;
    }

    /**
     * @return array<int, float>
     */
    private static function vaultCosts(): array
    {
        if (! self::hasTable('main_vault_balances')) {
            return [];
        }

        $costs = [];

        foreach (MainVaultBalance::query()->with('currency')->orderBy('id')->get() as $balance) {
            if (! $balance->currency instanceof Currency) {
                continue;
            }

            if ($balance->currency->isLibyanDinar()) {
                $costs[(int) $balance->currency_id] = 1.0;

                continue;
            }

            if ($balance->cost_price !== null && (float) $balance->cost_price > 0) {
                $costs[(int) $balance->currency_id] = round((float) $balance->cost_price, 6);
            }
        }

        return $costs;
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

    private static function hasAtmMachineBalanceColumn(): bool
    {
        $connection = (new AtmMachine)->getConnectionName();
        $table = (new AtmMachine)->getTable();

        if (is_string($connection) && $connection !== '') {
            return Schema::connection($connection)->hasColumn($table, 'current_balance');
        }

        return Schema::hasColumn($table, 'current_balance');
    }
}
