<?php

namespace App\Services;

use App\Enums\DailyMovementKind;
use App\Enums\DealLogAction;
use App\Enums\DealPayment;
use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\ExchangeDeal;
use App\Models\ExchangeDealLog;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkDay;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ExchangeTradeService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function trade(array $data, ?User $user): ExchangeDeal
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new ExchangeDeal)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): ExchangeDeal {
            if (! $user instanceof User || $user->role !== UserRole::Cashier) {
                throw ValidationException::withMessages([
                    'type' => 'البيع والشراء يتمان عن طريق الصراف فقط.',
                ]);
            }

            $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

            if (! $workDay instanceof WorkDay) {
                throw ValidationException::withMessages([
                    'type' => 'لا يمكن البيع أو الشراء قبل افتتاح العمل اليومي.',
                ]);
            }

            $cashierVault = CashierVault::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $cashierVault instanceof CashierVault || blank($cashierVault->branch_id)) {
                throw ValidationException::withMessages([
                    'type' => 'لا توجد عهدة نشطة لهذا الصراف.',
                ]);
            }

            $side = $data['type'] instanceof TradeSide
                ? $data['type']
                : TradeSide::tryFrom((string) ($data['type'] ?? ''));

            if (! $side instanceof TradeSide) {
                throw ValidationException::withMessages([
                    'type' => 'حدد بيعاً أو شراءً.',
                ]);
            }

            $rawPayment = $data['payment'] ?? DealPayment::Cash->value;
            $payment = $rawPayment instanceof DealPayment
                ? $rawPayment
                : DealPayment::tryFrom((string) $rawPayment);

            if (! $payment instanceof DealPayment) {
                throw ValidationException::withMessages([
                    'payment' => 'حدد كاش أو صك.',
                ]);
            }

            $currency = Currency::query()->find($data['currency_id'] ?? null);

            if (! $currency instanceof Currency || $currency->isLibyanDinar()) {
                throw ValidationException::withMessages([
                    'currency_id' => 'اختر عملة صعبة. الدينار الليبي هو مقابل العملية.',
                ]);
            }

            $customerId = (int) ($data['customer_id'] ?? 0);

            if ($customerId === 0 || ! Customer::query()->whereKey($customerId)->exists()) {
                throw ValidationException::withMessages([
                    'customer_id' => 'حدد الزبون.',
                ]);
            }

            $bankAccountId = self::bankAccountId($data, $side, $payment);

            $quantity = self::money($data['quantity'] ?? 0);
            $rate = self::rate($data['rate'] ?? 0);

            if ((float) $quantity <= 0 || (float) $rate <= 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'أدخل كمية وسعراً أكبر من صفر.',
                ]);
            }

            $lydAmount = self::money((float) $quantity * (float) $rate);
            $customer = Customer::query()->find($customerId);
            $paidAmount = self::paidAmount($customer instanceof Customer ? $customer : null, $lydAmount, $data);

            $mainVault = MainVault::query()
                ->where('branch_id', $cashierVault->branch_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $mainVault instanceof MainVault) {
                throw ValidationException::withMessages([
                    'currency_id' => 'لا توجد خزينة رئيسية نشطة لفرع الصراف.',
                ]);
            }

            $lyd = Currency::query()->where('code', 'LYD')->first();

            if (! $lyd instanceof Currency) {
                throw ValidationException::withMessages([
                    'currency_id' => 'الدينار الليبي غير معرّف.',
                ]);
            }

            $mainBalance = MainVaultBalance::query()
                ->where('main_vault_id', $mainVault->id)
                ->where('currency_id', $currency->id)
                ->lockForUpdate()
                ->first();

            $costPrice = null;
            $profit = null;

            if ($side === TradeSide::Sell) {
                self::ensureCashierBalance($cashierVault, (int) $currency->id, $quantity, $currency->code);
                $costPrice = self::rate($mainBalance?->cost_price ?? 0);
                $profit = self::money(((float) $rate - (float) $costPrice) * (float) $quantity);

                self::changeCashierBalance($cashierVault, (int) $currency->id, $quantity, false);
                self::movePaidLyd($cashierVault, (int) $lyd->id, $paidAmount, true);
            } else {
                self::movePaidLyd($cashierVault, (int) $lyd->id, $paidAmount, false);
                self::recalculatePurchaseCost($mainVault, $cashierVault, $currency, $mainBalance, $quantity, $rate);
                self::changeCashierBalance($cashierVault, (int) $currency->id, $quantity, true);
            }

            $deal = ExchangeDeal::query()->create([
                'work_day_id' => $workDay->id,
                'type' => $side,
                'payment' => $payment,
                'cashier_vault_id' => $cashierVault->id,
                'customer_id' => $customerId,
                'bank_account_id' => $bankAccountId,
                'currency_id' => $currency->id,
                'quantity' => $quantity,
                'rate' => $rate,
                'lyd_amount' => $lydAmount,
                'paid_amount' => $paidAmount,
                'cost_price' => $costPrice,
                'profit' => $profit,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'notes' => $data['notes'] ?? null,
                'status' => DealStatus::Posted,
            ]);

            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $cashierVault,
                $deal,
                DailyMovementKind::ExchangeDeal,
                $side->label().' '.$currency->code.' '.$quantity,
                $lydAmount,
            );

            self::postDealBalance($deal);
            self::syncPaidReceipt($deal);

            return $deal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function updateSale(ExchangeDeal $deal, array $data, ?User $user): ExchangeDeal
    {
        throw ValidationException::withMessages([
            'type' => 'لا يمكن تعديل المعاملة. يمكن إلغاؤها فقط.',
        ]);
    }

    public static function cancelSale(ExchangeDeal $deal, ?User $user): ExchangeDeal
    {
        if ($deal->account_to_cash) {
            return AccountToCashService::cancel($deal, $user);
        }

        if ($deal->type === TradeSide::Buy) {
            return self::cancelBuy($deal, $user);
        }

        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new ExchangeDeal)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($deal, $user): ExchangeDeal {
            $locked = self::lockedOpenSale($deal, $user);
            $before = self::snapshot($locked);
            $lyd = self::lydCurrency();
            $vault = self::actingVault($user);

            self::movePaidLyd($vault, (int) $lyd->id, self::money($locked->paid_amount ?? $locked->lyd_amount), false);
            self::changeCashierBalance($vault, (int) $locked->currency_id, self::money($locked->quantity), true);

            $locked->status = DealStatus::Cancelled;
            $locked->save();
            $locked->refresh();
            self::postDealBalance($locked, reverse: true);
            self::syncPaidReceipt($locked, remove: true);
            self::writeLog($locked, DealLogAction::Cancel, $user, $before, self::snapshot($locked));
            self::recordDealCancel($locked, $user, $vault);

            return $locked;
        });
    }

    private static function cancelBuy(ExchangeDeal $deal, ?User $user): ExchangeDeal
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new ExchangeDeal)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($deal, $user): ExchangeDeal {
            $locked = self::lockedOpenBuy($deal, $user);
            $before = self::snapshot($locked);
            $lyd = self::lydCurrency();
            $vault = self::actingVault($user);
            $currency = Currency::query()->find($locked->currency_id);

            if ($currency instanceof Currency) {
                self::reversePurchaseCost($vault, $currency, self::money($locked->quantity), self::rate($locked->rate));
            }

            self::movePaidLyd($vault, (int) $lyd->id, self::money($locked->paid_amount ?? $locked->lyd_amount), true);
            self::ensureCashierBalance($vault, (int) $locked->currency_id, self::money($locked->quantity), $currency?->code ?? 'العملة');
            self::changeCashierBalance($vault, (int) $locked->currency_id, self::money($locked->quantity), false);

            $locked->status = DealStatus::Cancelled;
            $locked->save();
            $locked->refresh();
            self::postDealBalance($locked, reverse: true);
            self::syncPaidReceipt($locked, remove: true);
            self::writeLog($locked, DealLogAction::Cancel, $user, $before, self::snapshot($locked));
            self::recordDealCancel($locked, $user, $vault);

            return $locked;
        });
    }

    private static function recordDealCancel(ExchangeDeal $deal, User $user, CashierVault $vault): void
    {
        $workDay = WorkDay::query()->where('status', WorkDayStatus::Open)->latest('id')->first();
        $currency = Currency::query()->find($deal->currency_id);

        if (! $workDay instanceof WorkDay) {
            return;
        }

        DailyMovementService::recordCashier(
            $workDay,
            $user,
            $vault,
            $deal,
            DailyMovementKind::ExchangeDealCancel,
            'إلغاء '.$deal->type->label().' '.($currency?->code ?? '').' '.$deal->quantity,
            $deal->lyd_amount,
        );
    }

    private static function lockedOpenSale(ExchangeDeal $deal, ?User $user): ExchangeDeal
    {
        if (! $user instanceof User || $user->role !== UserRole::Cashier) {
            throw ValidationException::withMessages([
                'type' => 'التعديل والإلغاء للصراف صاحب عملية البيع فقط.',
            ]);
        }

        $locked = ExchangeDeal::query()->lockForUpdate()->find($deal->id);

        if ($locked instanceof ExchangeDeal && $locked->account_to_cash) {
            throw ValidationException::withMessages([
                'type' => 'عملية من حساب إلى كاش تُسجَّل زوجاً ولا تُعدَّل من شاشة البيع.',
            ]);
        }

        if (! $locked instanceof ExchangeDeal || $locked->type !== TradeSide::Sell || $locked->status === DealStatus::Cancelled) {
            throw ValidationException::withMessages([
                'type' => 'يمكن تعديل أو إلغاء عملية بيع قائمة فقط.',
            ]);
        }

        $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

        if (! $workDay instanceof WorkDay || (int) $workDay->id !== (int) $locked->work_day_id) {
            throw ValidationException::withMessages([
                'type' => 'التعديل والإلغاء لعمليات يوم العمل المفتوح فقط.',
            ]);
        }

        $vault = self::actingVault($user);

        if ((int) $vault->id !== (int) $locked->cashier_vault_id) {
            throw ValidationException::withMessages([
                'type' => 'هذه العملية لعهدة صراف آخر.',
            ]);
        }

        return $locked;
    }

    private static function lockedOpenBuy(ExchangeDeal $deal, ?User $user): ExchangeDeal
    {
        if (! $user instanceof User || $user->role !== UserRole::Cashier) {
            throw ValidationException::withMessages([
                'type' => 'الإلغاء للصراف صاحب عملية الشراء فقط.',
            ]);
        }

        $locked = ExchangeDeal::query()->lockForUpdate()->find($deal->id);

        if ($locked instanceof ExchangeDeal && $locked->account_to_cash) {
            throw ValidationException::withMessages([
                'type' => 'عملية من حساب إلى كاش تُلغى زوجاً.',
            ]);
        }

        if (! $locked instanceof ExchangeDeal || $locked->type !== TradeSide::Buy || $locked->status === DealStatus::Cancelled) {
            throw ValidationException::withMessages([
                'type' => 'يمكن إلغاء عملية شراء قائمة فقط.',
            ]);
        }

        $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

        if (! $workDay instanceof WorkDay || (int) $workDay->id !== (int) $locked->work_day_id) {
            throw ValidationException::withMessages([
                'type' => 'الإلغاء لعمليات يوم العمل المفتوح فقط.',
            ]);
        }

        $vault = self::actingVault($user);

        if ((int) $vault->id !== (int) $locked->cashier_vault_id) {
            throw ValidationException::withMessages([
                'type' => 'هذه العملية لعهدة صراف آخر.',
            ]);
        }

        return $locked;
    }

    private static function actingVault(?User $user): CashierVault
    {
        $vault = CashierVault::query()
            ->where('user_id', $user?->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if (! $vault instanceof CashierVault) {
            throw ValidationException::withMessages([
                'type' => 'لا توجد عهدة نشطة لهذا الصراف.',
            ]);
        }

        return $vault;
    }

    private static function bankAccountId(array $data, TradeSide $side, DealPayment $payment): ?int
    {
        if ($side !== TradeSide::Sell || $payment !== DealPayment::Check) {
            return null;
        }

        $account = BankAccount::assertUsableLocal($data['bank_account_id'] ?? null, 'bank_account_id', 'حدد الحساب المصرفي.');

        return $account->id;
    }

    private static function lydCurrency(): Currency
    {
        $lyd = Currency::query()->where('code', 'LYD')->first();

        if (! $lyd instanceof Currency) {
            throw ValidationException::withMessages([
                'currency_id' => 'الدينار الليبي غير معرّف.',
            ]);
        }

        return $lyd;
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(ExchangeDeal $deal): array
    {
        $deal->load(['customer', 'currency', 'bankAccount']);

        return [
            'status' => $deal->status instanceof DealStatus ? $deal->status->value : (string) $deal->status,
            'type' => $deal->type instanceof TradeSide ? $deal->type->value : (string) $deal->type,
            'payment' => $deal->payment instanceof DealPayment ? $deal->payment->value : (string) $deal->payment,
            'customer_id' => $deal->customer_id,
            'customer_name' => $deal->customer?->name,
            'bank_account_id' => $deal->bank_account_id,
            'bank_account_name' => $deal->bankAccount?->label(),
            'currency_id' => $deal->currency_id,
            'currency_code' => $deal->currency?->code,
            'quantity' => (string) $deal->quantity,
            'rate' => (string) $deal->rate,
            'lyd_amount' => (string) $deal->lyd_amount,
            'paid_amount' => (string) $deal->paid_amount,
            'cost_price' => (string) $deal->cost_price,
            'profit' => (string) $deal->profit,
            'notes' => $deal->notes,
            'work_day_id' => $deal->work_day_id,
            'cashier_vault_id' => $deal->cashier_vault_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>|null  $after
     */
    private static function writeLog(ExchangeDeal $deal, DealLogAction $action, ?User $user, array $before, ?array $after): void
    {
        ExchangeDealLog::query()->create([
            'exchange_deal_id' => $deal->id,
            'action' => $action,
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'details' => self::logDetails($action, $before, $after),
            'before' => $before,
            'after' => $after,
        ]);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>|null  $after
     */
    private static function logDetails(DealLogAction $action, array $before, ?array $after): string
    {
        $labels = [
            'status' => 'الحالة',
            'payment' => 'الدفع',
            'customer_name' => 'الزبون',
            'bank_account_name' => 'الحساب المصرفي',
            'currency_code' => 'العملة',
            'quantity' => 'الكمية',
            'rate' => 'السعر',
            'lyd_amount' => 'مقابل الدينار',
            'paid_amount' => 'المدفوع',
            'cost_price' => 'التكلفة',
            'profit' => 'الربح',
            'notes' => 'الملاحظات',
        ];

        $lines = $action === DealLogAction::Cancel
            ? ['أُلغيت عملية البيع، وأُعيدت العملة إلى العهدة، وخُصم مقابل الدينار.']
            : ['عُدّلت عملية البيع.'];

        foreach ($labels as $key => $label) {
            $from = self::logValue($key, $before[$key] ?? null);
            $to = self::logValue($key, $after[$key] ?? null);
            $lines[] = $label.': '.$from.($action === DealLogAction::Edit ? ' ← '.$to : '');
        }

        return implode("\n", $lines);
    }

    private static function logValue(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($key) {
            'status' => DealStatus::tryFrom((string) $value)?->label() ?? (string) $value,
            'payment' => DealPayment::tryFrom((string) $value)?->label() ?? (string) $value,
            default => (string) $value,
        };
    }

    private static function recalculatePurchaseCost(
        MainVault $mainVault,
        CashierVault $cashierVault,
        Currency $currency,
        ?MainVaultBalance $mainBalance,
        string $quantity,
        string $rate,
    ): void {
        $cashierVaultIds = CashierVault::query()
            ->where('branch_id', $cashierVault->branch_id)
            ->pluck('id');

        $custodyHeld = (float) CashierVaultBalance::query()
            ->whereIn('cashier_vault_id', $cashierVaultIds)
            ->where('currency_id', $currency->id)
            ->lockForUpdate()
            ->sum('current_balance');

        $vaultHeld = (float) self::money($mainBalance?->current_balance ?? 0);
        $held = $vaultHeld + $custodyHeld;
        $purchased = (float) $quantity;
        $oldCost = (float) self::rate($mainBalance?->cost_price ?? 0);
        $average = $held <= 0
            ? (float) $rate
            : (($held * $oldCost) + ($purchased * (float) $rate)) / ($held + $purchased);

        if (! $mainBalance instanceof MainVaultBalance) {
            $mainBalance = new MainVaultBalance;
            $mainBalance->main_vault_id = $mainVault->id;
            $mainBalance->currency_id = $currency->id;
            $mainBalance->opening_balance = 0;
            $mainBalance->save();
        }

        $mainBalance->recalculatingCostPrice = true;
        $mainBalance->cost_price = self::rate($average);
        $mainBalance->save();
    }

    private static function reversePurchaseCost(CashierVault $cashierVault, Currency $currency, string $quantity, string $rate): void
    {
        $mainVault = MainVault::query()
            ->where('branch_id', $cashierVault->branch_id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if (! $mainVault instanceof MainVault) {
            return;
        }

        $mainBalance = MainVaultBalance::query()
            ->where('main_vault_id', $mainVault->id)
            ->where('currency_id', $currency->id)
            ->lockForUpdate()
            ->first();

        if (! $mainBalance instanceof MainVaultBalance) {
            return;
        }

        $cashierVaultIds = CashierVault::query()
            ->where('branch_id', $cashierVault->branch_id)
            ->pluck('id');

        $custodyHeld = (float) CashierVaultBalance::query()
            ->whereIn('cashier_vault_id', $cashierVaultIds)
            ->where('currency_id', $currency->id)
            ->lockForUpdate()
            ->sum('current_balance');

        $held = (float) self::money($mainBalance->current_balance) + $custodyHeld;
        $purchased = (float) $quantity;
        $before = $held - $purchased;

        if ($before <= 0.0005) {
            return;
        }

        $currentCost = (float) self::rate($mainBalance->cost_price ?? 0);
        $oldCost = (($held * $currentCost) - ($purchased * (float) $rate)) / $before;
        $mainBalance->recalculatingCostPrice = true;
        $mainBalance->cost_price = self::rate(max(0, $oldCost));
        $mainBalance->save();
    }

    private static function ensureCashierBalance(CashierVault $cashierVault, int $currencyId, string $amount, string $label): void
    {
        $available = self::money(CashierVaultBalance::query()
            ->where('cashier_vault_id', $cashierVault->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->value('current_balance') ?? 0);

        if (self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                'quantity' => 'رصيد العهدة من '.$label.' هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }
    }

    private static function changeCashierBalance(CashierVault $cashierVault, int $currencyId, string $amount, bool $add): void
    {
        $balance = CashierVaultBalance::query()
            ->where('cashier_vault_id', $cashierVault->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $balance instanceof CashierVaultBalance) {
            $balance = new CashierVaultBalance;
            $balance->cashier_vault_id = $cashierVault->id;
            $balance->currency_id = $currencyId;
            $balance->current_balance = '0.000';
        }

        $balance->current_balance = $add
            ? self::add($available, $amount)
            : self::subtract($available, $amount);
        $balance->save();
    }

    private static function paidAmount(?Customer $customer, string $lydAmount, array $data): string
    {
        $hasPaid = array_key_exists('paid_amount', $data) && $data['paid_amount'] !== null && $data['paid_amount'] !== '';
        $paid = $hasPaid ? self::money($data['paid_amount']) : null;

        if ($customer instanceof Customer && $customer->is_general) {
            if ($paid !== null && round((float) $paid, 3) !== round((float) $lydAmount, 3)) {
                throw ValidationException::withMessages([
                    'paid_amount' => 'الزبون العام يجب السداد بالكامل.',
                ]);
            }

            return $lydAmount;
        }

        $paid ??= '0.000';

        if ((float) $paid < 0) {
            throw ValidationException::withMessages([
                'paid_amount' => 'المدفوع لا يكون سالباً.',
            ]);
        }

        if (self::exceeds($paid, $lydAmount)) {
            throw ValidationException::withMessages([
                'paid_amount' => 'المدفوع لا يتجاوز قيمة المباع.',
            ]);
        }

        return $paid;
    }

    private static function movePaidLyd(CashierVault $cashierVault, int $lydId, string $paid, bool $add): void
    {
        if ((float) $paid <= 0) {
            return;
        }

        if (! $add) {
            self::ensureCashierBalance($cashierVault, $lydId, $paid, 'الدينار الليبي');
        }

        self::changeCashierBalance($cashierVault, $lydId, $paid, $add);
    }

    private static function syncPaidReceipt(ExchangeDeal $deal, bool $remove = false): void
    {
        $connection = (new Voucher)->getConnectionName();

        if (! Schema::connection($connection)->hasTable('vouchers')) {
            return;
        }

        $deal->loadMissing('customer');
        $paid = self::money($deal->paid_amount ?? 0);
        $remove = $remove || (float) $paid <= 0 || ($deal->customer instanceof Customer && $deal->customer->is_general);

        $existing = Voucher::query()->where('exchange_deal_id', $deal->id)->first();

        if ($remove) {
            $existing?->delete();

            return;
        }

        $lyd = self::lydCurrency();
        $isBuy = $deal->type === TradeSide::Buy;
        $attributes = [
            'type' => $isBuy ? VoucherType::Payment : VoucherType::Receipt,
            'customer_id' => $deal->customer_id,
            'currency_id' => $lyd->id,
            'amount' => $paid,
            'rate' => '1.000000',
            'voucher_date' => $existing?->voucher_date?->toDateString() ?? now()->toDateString(),
            'exchange_deal_id' => $deal->id,
        ];

        if ($existing instanceof Voucher) {
            $existing->fill($attributes)->save();

            return;
        }

        Voucher::query()->create([
            ...$attributes,
            'notes' => ($isBuy ? 'إيصال دفع عن عملية الشراء رقم ' : 'إيصال قبض عن عملية البيع رقم ').$deal->id,
        ]);
    }

    private static function postDealBalance(ExchangeDeal $deal, bool $reverse = false): void
    {
        $sell = $deal->type === TradeSide::Sell;

        CustomerBalanceLedger::apply(
            (int) $deal->customer_id,
            self::money($deal->lyd_amount),
            $reverse ? ! $sell : $sell,
        );
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, 3, '.', '');
    }

    private static function rate(mixed $value): string
    {
        return number_format((float) $value, 6, '.', '');
    }

    private static function add(string $left, string $right): string
    {
        return self::money((float) $left + (float) $right);
    }

    private static function subtract(string $left, string $right): string
    {
        return self::money((float) $left - (float) $right);
    }

    private static function exceeds(string $amount, string $available): bool
    {
        return round((float) $amount, 3) > round((float) $available, 3);
    }
}
