<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\DailyMovement;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkDay;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class VoucherCash
{
    public static function prepare(Voucher $voucher): void
    {
        if (filled($voucher->exchange_deal_id)) {
            return;
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        if (! $voucher->exists && self::journalExists($voucher) && ! WorkDay::current() instanceof WorkDay) {
            throw ValidationException::withMessages([
                'voucher_date' => 'لا يمكن تسجيل الإيصال قبل افتتاح العمل اليومي.',
            ]);
        }

        $target = self::target($voucher);

        if ($target === null) {
            return;
        }

        self::remember($voucher, $target);
        self::assertNetFunds($voucher, $target);
    }

    public static function sync(Voucher $voucher): void
    {
        if (filled($voucher->exchange_deal_id) || filled($voucher->getOriginal('exchange_deal_id'))) {
            return;
        }

        if (! $voucher->wasChanged(['currency_id', 'amount', 'type'])) {
            return;
        }

        $target = self::target($voucher);

        if ($target === null) {
            return;
        }

        foreach (self::deltas($voucher) as $currencyId => $delta) {
            if (abs($delta) < 0.0005) {
                continue;
            }

            self::change($voucher, $target, (int) $currencyId, self::money(abs($delta)), $delta > 0);
        }
    }

    public static function apply(Voucher $voucher, bool $reverse = false, bool $original = false): void
    {
        $dealId = $original ? $voucher->getOriginal('exchange_deal_id') : $voucher->exchange_deal_id;

        if (filled($dealId)) {
            return;
        }

        $target = self::target($voucher);

        if ($target === null) {
            return;
        }

        $currencyId = (int) ($original ? $voucher->getOriginal('currency_id') : $voucher->currency_id);
        $amount = self::money($original ? $voucher->getOriginal('amount') : $voucher->amount);
        $type = self::type($original ? $voucher->getOriginal('type') : $voucher->type);

        if (! $type instanceof VoucherType || (float) $amount <= 0) {
            return;
        }

        $add = $type === VoucherType::Receipt;

        if ($reverse) {
            $add = ! $add;
        }

        self::change($voucher, $target, $currencyId, $amount, $add);
    }

    public static function assertReversal(Voucher $voucher): void
    {
        if (filled($voucher->exchange_deal_id)) {
            return;
        }

        $target = self::target($voucher);

        if ($target === null) {
            return;
        }

        $type = self::type($voucher->type);

        if ($type !== VoucherType::Receipt) {
            return;
        }

        self::ensure($voucher, $target, (int) $voucher->currency_id, self::money($voucher->amount));
    }

    /**
     * @return array{0: int|null, 1: int|null}|null
     */
    private static function target(Voucher $voucher): ?array
    {
        $cashierId = self::storedId($voucher, 'cashier_vault_id');
        $mainId = self::storedId($voucher, 'main_vault_id');

        if ($cashierId || $mainId) {
            return [$cashierId, $mainId];
        }

        if ($voucher->exists || $voucher->wasRecentlyCreated) {
            $movement = self::movement($voucher);

            if ($movement instanceof DailyMovement && filled($movement->cashier_vault_id)) {
                return [(int) $movement->cashier_vault_id, null];
            }

            if ($movement instanceof DailyMovement && filled($movement->branch_id)) {
                $mainId = MainVault::query()
                    ->where('branch_id', $movement->branch_id)
                    ->where('is_active', true)
                    ->value('id');

                if ($mainId) {
                    return [null, (int) $mainId];
                }
            }
        }

        return self::targetFromUser($voucher);
    }

    /**
     * @return array{0: int|null, 1: int|null}|null
     */
    private static function targetFromUser(Voucher $voucher): ?array
    {
        $user = Auth::user();

        if (! $user instanceof User || ! self::balanceTableExists($voucher, $user)) {
            return null;
        }

        if ($user->role === UserRole::Cashier) {
            $vaultId = CashierVault::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->value('id');

            if (! $vaultId) {
                throw ValidationException::withMessages([
                    'type' => 'لا توجد خزينة نشطة للصراف.',
                ]);
            }

            return [(int) $vaultId, null];
        }

        return [null, (int) self::mainVault($user)->id];
    }

    /**
     * @param  array{0: int|null, 1: int|null}  $target
     */
    private static function remember(Voucher $voucher, array $target): void
    {
        [$cashierId, $mainId] = $target;

        if ($cashierId && self::hasColumn($voucher, 'cashier_vault_id') && blank($voucher->cashier_vault_id)) {
            $voucher->cashier_vault_id = $cashierId;
        }

        if ($mainId && self::hasColumn($voucher, 'main_vault_id') && blank($voucher->main_vault_id)) {
            $voucher->main_vault_id = $mainId;
        }
    }

    /**
     * @param  array{0: int|null, 1: int|null}  $target
     */
    private static function assertNetFunds(Voucher $voucher, array $target): void
    {
        foreach (self::deltas($voucher) as $currencyId => $delta) {
            if ($delta < -0.0005) {
                self::ensure($voucher, $target, (int) $currencyId, self::money(abs($delta)));
            }
        }
    }

    /**
     * @return array<int, float>
     */
    private static function deltas(Voucher $voucher): array
    {
        $deltas = [];

        if ($voucher->exists && blank($voucher->getOriginal('exchange_deal_id'))) {
            $oldType = self::type($voucher->getOriginal('type'));

            if ($oldType instanceof VoucherType) {
                $sign = $oldType === VoucherType::Receipt ? 1 : -1;
                $currencyId = (int) $voucher->getOriginal('currency_id');
                $deltas[$currencyId] = ($deltas[$currencyId] ?? 0) - ($sign * (float) $voucher->getOriginal('amount'));
            }
        }

        $newType = self::type($voucher->type);

        if ($newType instanceof VoucherType) {
            $sign = $newType === VoucherType::Receipt ? 1 : -1;
            $currencyId = (int) $voucher->currency_id;
            $deltas[$currencyId] = ($deltas[$currencyId] ?? 0) + ($sign * (float) $voucher->amount);
        }

        return $deltas;
    }

    /**
     * @param  array{0: int|null, 1: int|null}  $target
     */
    private static function ensure(Voucher $voucher, array $target, int $currencyId, string $amount): void
    {
        if ((float) $amount <= 0) {
            return;
        }

        [$cashierId, $mainId] = $target;
        $available = $cashierId
            ? self::cashierAvailable($cashierId, $currencyId)
            : self::mainAvailable($mainId, $currencyId);
        $code = (string) (Currency::query()->whereKey($currencyId)->value('code') ?: 'العملة');
        $place = $cashierId ? 'خزينة الصراف' : 'الخزينة الرئيسية';

        if (self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                'amount' => 'رصيد '.$place.' من '.$code.' هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }
    }

    /**
     * @param  array{0: int|null, 1: int|null}  $target
     */
    private static function change(Voucher $voucher, array $target, int $currencyId, string $amount, bool $add): void
    {
        [$cashierId, $mainId] = $target;

        DB::connection(self::connection($voucher))->transaction(function () use ($cashierId, $mainId, $currencyId, $amount, $add): void {
            if ($cashierId) {
                self::changeCashier($cashierId, $currencyId, $amount, $add);

                return;
            }

            if ($mainId) {
                self::changeMain($mainId, $currencyId, $amount, $add);
            }
        });
    }

    private static function changeCashier(int $vaultId, int $currencyId, string $amount, bool $add): void
    {
        $balance = CashierVaultBalance::query()
            ->where('cashier_vault_id', $vaultId)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $add && self::exceeds($amount, $available)) {
            self::failFunds(true, $currencyId, $available, $amount);
        }

        if (! $balance instanceof CashierVaultBalance) {
            $balance = new CashierVaultBalance;
            $balance->cashier_vault_id = $vaultId;
            $balance->currency_id = $currencyId;
            $balance->current_balance = '0.000';
        }

        $balance->current_balance = self::money((float) $available + ((float) $amount * ($add ? 1 : -1)));
        $balance->save();
    }

    private static function changeMain(int $vaultId, int $currencyId, string $amount, bool $add): void
    {
        $balance = MainVaultBalance::query()
            ->where('main_vault_id', $vaultId)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $add && self::exceeds($amount, $available)) {
            self::failFunds(false, $currencyId, $available, $amount);
        }

        if (! $balance instanceof MainVaultBalance) {
            $balance = new MainVaultBalance;
            $balance->main_vault_id = $vaultId;
            $balance->currency_id = $currencyId;
            $balance->opening_balance = 0;
            $balance->save();
            $available = self::money($balance->current_balance);
        }

        $balance->setCurrentBalance(self::money((float) $available + ((float) $amount * ($add ? 1 : -1))));
        $balance->save();
    }

    private static function mainVault(User $user): MainVault
    {
        $branchId = $user->branch_id;

        if (blank($branchId) && CompanySetting::hidesBranchChoice()) {
            $branchId = Branch::query()->orderBy('id')->value('id');
        }

        $vault = filled($branchId)
            ? MainVault::query()->where('branch_id', $branchId)->where('is_active', true)->first()
            : null;

        if (! $vault instanceof MainVault) {
            throw ValidationException::withMessages([
                'type' => 'لا توجد خزينة رئيسية للفرع.',
            ]);
        }

        return $vault;
    }

    private static function cashierAvailable(int $vaultId, int $currencyId): string
    {
        return self::money(CashierVaultBalance::query()
            ->where('cashier_vault_id', $vaultId)
            ->where('currency_id', $currencyId)
            ->value('current_balance') ?? 0);
    }

    private static function mainAvailable(?int $vaultId, int $currencyId): string
    {
        if (! $vaultId) {
            return '0.000';
        }

        return self::money(MainVaultBalance::query()
            ->where('main_vault_id', $vaultId)
            ->where('currency_id', $currencyId)
            ->value('current_balance') ?? 0);
    }

    private static function failFunds(bool $cashier, int $currencyId, string $available, string $amount): void
    {
        $code = (string) (Currency::query()->whereKey($currencyId)->value('code') ?: 'العملة');
        $place = $cashier ? 'خزينة الصراف' : 'الخزينة الرئيسية';

        throw ValidationException::withMessages([
            'amount' => 'رصيد '.$place.' من '.$code.' هو '.$available.' ولا يكفي لخصم '.$amount.'.',
        ]);
    }

    private static function movement(Voucher $voucher): ?DailyMovement
    {
        if (! self::journalExists($voucher) || ! $voucher->getKey()) {
            return null;
        }

        $movement = $voucher->dailyMovement()->first();

        return $movement instanceof DailyMovement ? $movement : null;
    }

    private static function balanceTableExists(Voucher $voucher, User $user): bool
    {
        $table = $user->role === UserRole::Cashier ? 'cashier_vault_balances' : 'main_vault_balances';

        return Schema::connection(self::connection($voucher))->hasTable($table);
    }

    private static function journalExists(Voucher $voucher): bool
    {
        return Schema::connection(self::connection($voucher))->hasTable('daily_movements');
    }

    private static function storedId(Voucher $voucher, string $column): ?int
    {
        if (! self::hasColumn($voucher, $column)) {
            return null;
        }

        $value = $voucher->getAttribute($column);

        return filled($value) ? (int) $value : null;
    }

    private static function hasColumn(Voucher $voucher, string $column): bool
    {
        return Schema::connection(self::connection($voucher))->hasColumn($voucher->getTable(), $column);
    }

    private static function connection(Voucher $voucher): string
    {
        $connection = $voucher->getConnectionName();

        return is_string($connection) && $connection !== '' ? $connection : (string) config('database.default');
    }

    private static function type(mixed $type): ?VoucherType
    {
        return $type instanceof VoucherType ? $type : VoucherType::tryFrom((string) $type);
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, 3, '.', '');
    }

    private static function exceeds(string $amount, string $available): bool
    {
        return round((float) $amount, 3) > round((float) $available, 3);
    }
}
