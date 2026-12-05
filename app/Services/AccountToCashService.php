<?php

namespace App\Services;

use App\Enums\DailyMovementKind;
use App\Enums\DealPayment;
use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeDeal;
use App\Models\User;
use App\Models\WorkDay;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AccountToCashService
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{sell: ExchangeDeal, buy: ExchangeDeal, quantity: string, bank: string, cash: string, spread: string}
     */
    public static function execute(array $data, ?User $user): array
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new ExchangeDeal)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user, $connection): array {
            if (! $user instanceof User || $user->role !== UserRole::Cashier) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'من حساب إلى كاش يتم عن طريق الصراف فقط.',
                ]);
            }

            $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

            if (! $workDay instanceof WorkDay) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'لا يمكن تنفيذ العملية قبل افتتاح العمل اليومي.',
                ]);
            }

            $vault = CashierVault::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $vault instanceof CashierVault || blank($vault->branch_id)) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'لا توجد عهدة نشطة لهذا الصراف.',
                ]);
            }

            $usd = Currency::query()->where('code', 'USD')->first();
            $lyd = Currency::query()->where('code', 'LYD')->first();

            if (! $usd instanceof Currency || ! $lyd instanceof Currency) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'عرّف الدولار الأمريكي والدينار الليبي أولاً.',
                ]);
            }

            $customerId = (int) ($data['customer_id'] ?? 0);

            if ($customerId === 0 || ! Customer::query()->whereKey($customerId)->exists()) {
                throw ValidationException::withMessages([
                    'customer_id' => 'حدد الزبون.',
                ]);
            }

            $account = BankAccount::assertUsableLocal($data['bank_account_id'] ?? null, 'bank_account_id', 'حدد الحساب المصرفي.');
            $figures = self::figures($data['cash_amount'] ?? null, $data['sell_rate'] ?? null, $data['buy_rate'] ?? null);

            self::ensureCashier($vault, (int) $usd->id, $figures['quantity'], 'الدولار الأمريكي', 'cash_amount', 'ولا يكفي لبيع');
            self::ensureCashier($vault, (int) $lyd->id, $figures['cash'], 'الدينار الليبي', 'cash_amount', 'ولا يكفي لتسليم');

            $stamp = Schema::connection($connection)->hasColumn('exchange_deals', 'account_to_cash');

            $sell = self::deal($workDay, $vault, $user, $usd, $customerId, $account->id, TradeSide::Sell, DealPayment::Check, $figures, $figures['sell_rate'], $figures['bank'], $figures['spread'], $stamp);
            $buy = self::deal($workDay, $vault, $user, $usd, $customerId, null, TradeSide::Buy, DealPayment::Cash, $figures, $figures['buy_rate'], $figures['cash'], null, $stamp);

            $sell->notes = 'من حساب إلى كاش — شراء رقم '.$buy->id;
            $buy->notes = 'من حساب إلى كاش — بيع رقم '.$sell->id;
            $sell->save();
            $buy->save();

            self::changeBank($account, (int) $lyd->id, $figures['bank']);
            self::changeCashier($vault, (int) $lyd->id, $figures['cash'], false);

            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $vault,
                $sell,
                DailyMovementKind::ExchangeDeal,
                'بيع USD '.$figures['quantity'].' من حساب إلى كاش',
                $figures['bank'],
            );
            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $vault,
                $buy,
                DailyMovementKind::ExchangeDeal,
                'شراء USD '.$figures['quantity'].' من حساب إلى كاش',
                $figures['cash'],
            );

            return [
                'sell' => $sell,
                'buy' => $buy,
                'quantity' => $figures['quantity'],
                'bank' => $figures['bank'],
                'cash' => $figures['cash'],
                'spread' => $figures['spread'],
            ];
        });
    }

    public static function cancel(ExchangeDeal $deal, ?User $user): ExchangeDeal
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new ExchangeDeal)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($deal, $user): ExchangeDeal {
            if (! $user instanceof User || $user->role !== UserRole::Cashier) {
                throw ValidationException::withMessages([
                    'type' => 'إلغاء من حساب إلى كاش للصراف صاحب العملية فقط.',
                ]);
            }

            $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();
            $locked = ExchangeDeal::query()->lockForUpdate()->find($deal->id);

            if (! $locked instanceof ExchangeDeal || ! $locked->account_to_cash) {
                throw ValidationException::withMessages([
                    'type' => 'هذه ليست عملية من حساب إلى كاش.',
                ]);
            }

            $other = self::counterpart($locked);
            $sell = $locked->type === TradeSide::Sell ? $locked : $other;
            $buy = $locked->type === TradeSide::Buy ? $locked : $other;

            if ($sell->status === DealStatus::Cancelled || $buy->status === DealStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'type' => 'عملية من حساب إلى كاش ملغاة.',
                ]);
            }

            if (! $workDay instanceof WorkDay || (int) $workDay->id !== (int) $sell->work_day_id || (int) $workDay->id !== (int) $buy->work_day_id) {
                throw ValidationException::withMessages([
                    'type' => 'الإلغاء لعمليات يوم العمل المفتوح فقط.',
                ]);
            }

            $vault = CashierVault::query()->where('user_id', $user->id)->where('is_active', true)->lockForUpdate()->first();

            if (! $vault instanceof CashierVault || (int) $vault->id !== (int) $sell->cashier_vault_id || (int) $vault->id !== (int) $buy->cashier_vault_id) {
                throw ValidationException::withMessages([
                    'type' => 'هذه العملية لعهدة صراف آخر.',
                ]);
            }

            $lyd = Currency::query()->where('code', 'LYD')->first();
            $account = BankAccount::query()->lockForUpdate()->find($sell->bank_account_id);

            if (! $lyd instanceof Currency || ! $account instanceof BankAccount) {
                throw ValidationException::withMessages([
                    'type' => 'تعذر عكس الحساب المصرفي لهذه العملية.',
                ]);
            }

            self::changeBank($account, (int) $lyd->id, self::money($sell->lyd_amount), false);
            self::changeCashier($vault, (int) $lyd->id, self::money($buy->lyd_amount), true);

            $sell->status = DealStatus::Cancelled;
            $buy->status = DealStatus::Cancelled;
            $sell->save();
            $buy->save();

            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $vault,
                $sell,
                DailyMovementKind::ExchangeDealCancel,
                'إلغاء بيع USD '.self::money($sell->quantity).' من حساب إلى كاش',
                $sell->lyd_amount,
            );
            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $vault,
                $buy,
                DailyMovementKind::ExchangeDealCancel,
                'إلغاء شراء USD '.self::money($buy->quantity).' من حساب إلى كاش',
                $buy->lyd_amount,
            );

            return $locked->refresh();
        });
    }

    private static function counterpart(ExchangeDeal $deal): ExchangeDeal
    {
        if (! preg_match('/رقم\s+(\d+)/u', (string) $deal->notes, $matches)) {
            throw ValidationException::withMessages([
                'type' => 'تعذر العثور على زوج عملية من حساب إلى كاش.',
            ]);
        }

        $other = ExchangeDeal::query()->lockForUpdate()->find((int) $matches[1]);

        if (! $other instanceof ExchangeDeal || ! $other->account_to_cash || (int) $other->id === (int) $deal->id) {
            throw ValidationException::withMessages([
                'type' => 'تعذر العثور على زوج عملية من حساب إلى كاش.',
            ]);
        }

        return $other;
    }

    /**
     * @return array{quantity: string, bank: string, cash: string, spread: string, sell_rate: string, buy_rate: string}|null
     */
    public static function preview(mixed $cashAmount, mixed $sellRate, mixed $buyRate): ?array
    {
        try {
            return self::figures($cashAmount, $sellRate, $buyRate);
        } catch (ValidationException) {
            return null;
        }
    }

    /**
     * @return array{quantity: string, bank: string, cash: string, spread: string, sell_rate: string, buy_rate: string}
     */
    public static function figures(mixed $cashAmount, mixed $sellRate, mixed $buyRate): array
    {
        $cash = self::money($cashAmount);
        $sell = self::rate($sellRate);
        $buy = self::rate($buyRate);

        if ((float) $cash <= 0) {
            throw ValidationException::withMessages([
                'cash_amount' => 'أدخل المبلغ النقدي أكبر من صفر.',
            ]);
        }

        if ((float) $sell <= 0 || (float) $buy <= 0) {
            throw ValidationException::withMessages([
                'sell_rate' => 'أدخل سعر البيع وسعر الشراء أكبر من صفر.',
            ]);
        }

        $quantity = self::money((float) $cash / (float) $buy);

        if ((float) $quantity <= 0) {
            throw ValidationException::withMessages([
                'buy_rate' => 'سعر الشراء يجعل كمية الدولار صفراً.',
            ]);
        }

        $bank = self::money((float) $quantity * (float) $sell);

        return [
            'quantity' => $quantity,
            'bank' => $bank,
            'cash' => $cash,
            'spread' => self::money((float) $bank - (float) $cash),
            'sell_rate' => $sell,
            'buy_rate' => $buy,
        ];
    }

    /**
     * @param  array{quantity: string}  $figures
     */
    private static function deal(
        WorkDay $workDay,
        CashierVault $vault,
        User $user,
        Currency $usd,
        int $customerId,
        ?int $bankAccountId,
        TradeSide $side,
        DealPayment $payment,
        array $figures,
        string $rate,
        string $lydAmount,
        ?string $profit,
        bool $stamp,
    ): ExchangeDeal {
        $attributes = [
            'work_day_id' => $workDay->id,
            'type' => $side,
            'payment' => $payment,
            'cashier_vault_id' => $vault->id,
            'customer_id' => $customerId,
            'bank_account_id' => $bankAccountId,
            'currency_id' => $usd->id,
            'quantity' => $figures['quantity'],
            'rate' => $rate,
            'lyd_amount' => $lydAmount,
            'paid_amount' => $lydAmount,
            'cost_price' => null,
            'profit' => $profit,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'status' => DealStatus::Posted,
        ];

        if ($stamp) {
            $attributes['account_to_cash'] = true;
        }

        return ExchangeDeal::query()->create($attributes);
    }

    private static function ensureCashier(CashierVault $vault, int $currencyId, string $amount, string $label, string $field, string $reason): void
    {
        $available = self::money(CashierVaultBalance::query()
            ->where('cashier_vault_id', $vault->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->value('current_balance') ?? 0);

        if (round((float) $amount, 3) > round((float) $available, 3)) {
            throw ValidationException::withMessages([
                $field => 'رصيد خزينة الصراف من '.$label.' هو '.$available.' '.$reason.' '.$amount.'.',
            ]);
        }
    }

    private static function changeCashier(CashierVault $vault, int $currencyId, string $amount, bool $add): void
    {
        $balance = CashierVaultBalance::query()
            ->where('cashier_vault_id', $vault->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        if (! $balance instanceof CashierVaultBalance) {
            $balance = new CashierVaultBalance;
            $balance->cashier_vault_id = $vault->id;
            $balance->currency_id = $currencyId;
            $balance->current_balance = '0.000';
        }

        $current = (float) $balance->current_balance;
        $balance->current_balance = self::money($current + ((float) $amount * ($add ? 1 : -1)));
        $balance->save();
    }

    private static function changeBank(BankAccount $account, int $lydId, string $amount, bool $add = true): void
    {
        $balance = BankAccountBalance::query()
            ->where('bank_account_id', $account->id)
            ->where('currency_id', $lydId)
            ->lockForUpdate()
            ->first();

        if (! $balance instanceof BankAccountBalance) {
            $balance = new BankAccountBalance;
            $balance->bank_account_id = $account->id;
            $balance->currency_id = $lydId;
            $balance->opening_balance = 0;
            $balance->save();
        }

        $current = (float) $balance->current_balance;

        if (! $add && round((float) $amount, 3) > round($current, 3)) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'رصيد الحساب المصرفي من الدينار الليبي هو '.self::money($current).' ولا يكفي لخصم '.$amount.'.',
            ]);
        }

        $balance->current_balance = self::money($current + ((float) $amount * ($add ? 1 : -1)));
        $balance->save();
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, 3, '.', '');
    }

    private static function rate(mixed $value): string
    {
        return number_format((float) $value, 6, '.', '');
    }
}
