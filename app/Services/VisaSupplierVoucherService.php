<?php

namespace App\Services;

use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Enums\VisaCardSettlement;
use App\Enums\VoucherType;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\User;
use App\Models\VisaCard;
use App\Models\VisaSupplier;
use App\Models\VisaSupplierVoucher;
use App\Models\WorkDay;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VisaSupplierVoucherService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function post(array $data, ?User $user): VisaSupplierVoucher
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaSupplierVoucher)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): VisaSupplierVoucher {
            [$user, $workDay, $vault] = self::cashierContext($user);
            $supplier = self::supplier($data['visa_supplier_id'] ?? null);
            $type = self::type($data['type'] ?? VoucherType::Payment->value);
            $amount = self::money($data['amount'] ?? 0);
            $settlement = self::settlement($data['settlement'] ?? VisaCardSettlement::Cash->value);
            $bank = $settlement === VisaCardSettlement::Bank
                ? self::localBank($data['bank_account_id'] ?? null)
                : null;

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'أدخل مبلغاً أكبر من صفر.',
                ]);
            }

            if ($supplier->is_general) {
                throw ValidationException::withMessages([
                    'visa_supplier_id' => 'إيصالات التعامل اليدوي لزبائن الفيزا المعروفين فقط. الزبون العام يُسدَّد مع شراء البطاقة.',
                ]);
            }

            self::moveCash($vault, $amount, $settlement, $bank, $type === VoucherType::Receipt, 'amount');

            $voucher = VisaSupplierVoucher::query()->create([
                'type' => $type,
                'visa_supplier_id' => $supplier->id,
                'amount' => $amount,
                'voucher_date' => $data['voucher_date'] ?? $workDay->work_date?->toDateString() ?? now()->toDateString(),
                'settlement' => $settlement,
                'bank_account_id' => $bank?->id,
                'visa_card_id' => null,
                'work_day_id' => $workDay->id,
                'cashier_vault_id' => $vault->id,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'notes' => self::notes($data['notes'] ?? null),
            ]);

            VisaSupplierBalanceLedger::applyVoucher((int) $supplier->id, $amount, $type);

            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $vault,
                $voucher,
                $type === VoucherType::Payment
                    ? DailyMovementKind::VisaSupplierPayment
                    : DailyMovementKind::VisaSupplierReceipt,
                $voucher->label().' — '.$supplier->name,
                $amount,
            );

            return $voucher;
        });
    }

    public static function recordPurchasePayment(
        VisaCard $card,
        VisaSupplier $supplier,
        string $purchasePrice,
        string $paidAmount,
        VisaCardSettlement $settlement,
        ?BankAccount $bank,
        User $user,
        WorkDay $workDay,
        CashierVault $vault,
    ): VisaSupplierVoucher {
        $voucher = VisaSupplierVoucher::query()->create([
            'type' => VoucherType::Payment,
            'visa_supplier_id' => $supplier->id,
            'amount' => $paidAmount,
            'voucher_date' => $workDay->work_date?->toDateString() ?? now()->toDateString(),
            'settlement' => $settlement,
            'bank_account_id' => $bank?->id,
            'visa_card_id' => $card->id,
            'work_day_id' => $workDay->id,
            'cashier_vault_id' => $vault->id,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'notes' => 'دفع شراء بطاقة '.$card->code,
        ]);

        VisaSupplierBalanceLedger::applyPurchase((int) $supplier->id, $purchasePrice, $paidAmount);

        return $voucher;
    }

    public static function reversePurchasePayment(VisaCard $card): void
    {
        $voucher = VisaSupplierVoucher::query()
            ->where('visa_card_id', $card->id)
            ->where('type', VoucherType::Payment->value)
            ->lockForUpdate()
            ->first();

        if (! $voucher instanceof VisaSupplierVoucher) {
            return;
        }

        VisaSupplierBalanceLedger::applyPurchase(
            (int) $voucher->visa_supplier_id,
            self::money($card->purchase_price),
            self::money($voucher->amount),
            reverse: true,
        );

        $voucher->delete();
    }

    public static function cancel(VisaSupplierVoucher $voucher, ?User $user): void
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaSupplierVoucher)->getConnectionName();

        DB::connection($connection)->transaction(function () use ($voucher, $user): void {
            [$user, $workDay, $vault] = self::cashierContext($user);
            $locked = VisaSupplierVoucher::query()->lockForUpdate()->findOrFail($voucher->id);

            if ($locked->isLinkedToCard()) {
                throw ValidationException::withMessages([
                    'amount' => 'يُلغى إيصال شراء البطاقة مع إلغاء البطاقة.',
                ]);
            }

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages([
                    'amount' => 'الإيصال ملغى.',
                ]);
            }

            if ((int) $locked->work_day_id !== (int) $workDay->id
                || (int) $locked->user_id !== (int) $user->id
                || (int) $locked->cashier_vault_id !== (int) $vault->id) {
                throw ValidationException::withMessages([
                    'amount' => 'الإلغاء لصراف الإيصال وفي يوم عمله المفتوح فقط.',
                ]);
            }

            $settlement = $locked->settlement instanceof VisaCardSettlement
                ? $locked->settlement
                : VisaCardSettlement::Cash;
            $bank = $settlement === VisaCardSettlement::Bank && filled($locked->bank_account_id)
                ? self::localBank($locked->bank_account_id)
                : null;
            $type = $locked->type instanceof VoucherType ? $locked->type : VoucherType::Payment;

            self::moveCash(
                $vault,
                self::money($locked->amount),
                $settlement,
                $bank,
                $type !== VoucherType::Receipt,
                'amount',
            );

            VisaSupplierBalanceLedger::applyVoucher(
                (int) $locked->visa_supplier_id,
                self::money($locked->amount),
                $type,
                reverse: true,
            );

            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $vault,
                $locked,
                DailyMovementKind::VisaSupplierVoucherCancel,
                'إلغاء '.$locked->label(),
                self::money($locked->amount),
            );
        });
    }

    /**
     * @return array{0: User, 1: WorkDay, 2: CashierVault}
     */
    private static function cashierContext(?User $user): array
    {
        if (! $user instanceof User || $user->role !== UserRole::Cashier) {
            throw ValidationException::withMessages([
                'amount' => 'إيصالات زبائن الفيزا من صلاحية الصراف فقط.',
            ]);
        }

        $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

        if (! $workDay instanceof WorkDay) {
            throw ValidationException::withMessages([
                'voucher_date' => 'لا يمكن تسجيل الإيصال قبل افتتاح العمل اليومي.',
            ]);
        }

        $vault = CashierVault::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if (! $vault instanceof CashierVault) {
            throw ValidationException::withMessages([
                'amount' => 'لا توجد عهدة نشطة لهذا الصراف.',
            ]);
        }

        return [$user, $workDay, $vault];
    }

    private static function supplier(mixed $id): VisaSupplier
    {
        $supplier = VisaSupplier::query()->find($id);

        if (! $supplier instanceof VisaSupplier) {
            throw ValidationException::withMessages([
                'visa_supplier_id' => 'اختر زبون فيزا.',
            ]);
        }

        return $supplier;
    }

    private static function type(mixed $value): VoucherType
    {
        $type = $value instanceof VoucherType ? $value : VoucherType::tryFrom((string) $value);

        if (! $type instanceof VoucherType) {
            throw ValidationException::withMessages([
                'type' => 'حدد دفع أو قبض.',
            ]);
        }

        return $type;
    }

    private static function settlement(mixed $value): VisaCardSettlement
    {
        $settlement = $value instanceof VisaCardSettlement
            ? $value
            : VisaCardSettlement::tryFrom((string) $value);

        if (! $settlement instanceof VisaCardSettlement) {
            throw ValidationException::withMessages([
                'settlement' => 'حدد نقدي أو صك.',
            ]);
        }

        return $settlement;
    }

    private static function localBank(mixed $id): BankAccount
    {
        return BankAccount::assertUsableLocal($id, 'bank_account_id', 'اختر مصرفاً محلياً نشطاً.');
    }

    private static function moveCash(
        CashierVault $vault,
        string $amount,
        VisaCardSettlement $settlement,
        ?BankAccount $bank,
        bool $add,
        string $errorKey,
    ): void {
        $lyd = Currency::query()->where('code', 'LYD')->first();

        if (! $lyd instanceof Currency) {
            throw ValidationException::withMessages([
                $errorKey => 'الدينار الليبي غير معرّف.',
            ]);
        }

        if ($settlement === VisaCardSettlement::Bank) {
            if (! $bank instanceof BankAccount) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'اختر مصرفاً محلياً نشطاً.',
                ]);
            }

            $balance = BankAccountBalance::query()
                ->where('bank_account_id', $bank->id)
                ->where('currency_id', $lyd->id)
                ->lockForUpdate()
                ->first();

            $available = self::money($balance?->current_balance ?? 0);

            if (! $add && self::exceeds($amount, $available)) {
                throw ValidationException::withMessages([
                    $errorKey => 'رصيد الحساب المصرفي من الدينار هو '.$available.' ولا يكفي لخصم '.$amount.'.',
                ]);
            }

            if (! $balance instanceof BankAccountBalance) {
                $balance = new BankAccountBalance;
                $balance->bank_account_id = $bank->id;
                $balance->currency_id = $lyd->id;
                $balance->opening_balance = 0;
                $balance->current_balance = '0.000';
            }

            $balance->current_balance = self::money((float) $available + ((float) $amount * ($add ? 1 : -1)));
            $balance->save();

            return;
        }

        $balance = CashierVaultBalance::query()
            ->where('cashier_vault_id', $vault->id)
            ->where('currency_id', $lyd->id)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $add && self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                $errorKey => 'رصيد خزينة الصراف من الدينار هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }

        if (! $balance instanceof CashierVaultBalance) {
            $balance = new CashierVaultBalance;
            $balance->cashier_vault_id = $vault->id;
            $balance->currency_id = $lyd->id;
            $balance->current_balance = '0.000';
        }

        $balance->current_balance = self::money((float) $available + ((float) $amount * ($add ? 1 : -1)));
        $balance->save();
    }

    private static function money(mixed $value): string
    {
        return number_format((float) str_replace([',', ' '], '', trim((string) $value)), 3, '.', '');
    }

    private static function exceeds(string $amount, string $available): bool
    {
        return round((float) $amount, 3) > round((float) $available, 3);
    }

    private static function notes(mixed $value): ?string
    {
        $notes = trim((string) $value);

        return $notes === '' ? null : $notes;
    }
}
