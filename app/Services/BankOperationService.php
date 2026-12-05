<?php

namespace App\Services;

use App\Enums\DailyMovementKind;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankOperation;
use App\Models\BankOperationType;
use App\Models\Currency;
use App\Models\User;
use App\Models\WorkDay;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankOperationService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function post(array $data, ?User $user): BankOperation
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new BankOperation)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): BankOperation {
            $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

            if (! $workDay instanceof WorkDay) {
                throw ValidationException::withMessages([
                    'operation_date' => 'لا يمكن تسجيل عملية مصرفية قبل افتتاح العمل اليومي.',
                ]);
            }

            $account = BankAccount::assertUsableLocal(
                $data['bank_account_id'] ?? null,
                'bank_account_id',
                'اختر حساباً مصرفياً نشطاً.',
            );

            $type = BankOperationType::query()->lockForUpdate()->find($data['bank_operation_type_id'] ?? null);

            if (! $type instanceof BankOperationType || ! $type->is_active || ! $type->effect) {
                throw ValidationException::withMessages([
                    'bank_operation_type_id' => 'اختر نوع عملية متاحاً.',
                ]);
            }

            $currency = Currency::query()->find($data['currency_id'] ?? null);

            if (! $currency instanceof Currency || ! $currency->is_active || ! $account->allowsCurrency($currency)) {
                throw ValidationException::withMessages([
                    'currency_id' => 'اختر عملة مقبولة في هذا الحساب.',
                ]);
            }

            $amount = self::money($data['amount'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'أدخل قيمة أكبر من صفر.',
                ]);
            }

            if (blank($data['operation_date'] ?? null)) {
                throw ValidationException::withMessages([
                    'operation_date' => 'حدد تاريخ العملية.',
                ]);
            }

            self::move($account, $currency->id, $amount, $type->effect->adds());

            $operation = BankOperation::query()->create([
                'bank_account_id' => $account->id,
                'currency_id' => $currency->id,
                'bank_operation_type_id' => $type->id,
                'operation_date' => $data['operation_date'],
                'amount' => $amount,
                'user_id' => $user?->id,
                'user_name' => $user?->name,
            ]);

            if ($user instanceof User) {
                DailyMovementService::recordManager(
                    $workDay,
                    $user,
                    $operation,
                    DailyMovementKind::BankOperation,
                    'عملية مصرفية — '.$type->name.' '.strtoupper((string) $currency->code).' '.Numbers::format($amount, 3),
                    $amount,
                );
            }

            return $operation;
        });
    }

    private static function move(BankAccount $account, int $currencyId, string $amount, bool $add): void
    {
        $balance = BankAccountBalance::query()
            ->where('bank_account_id', $account->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $add && self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                'amount' => 'رصيد الحساب من '.$account->label().' هو '.Numbers::format($available, 3).' ولا يكفي لهذه العملية.',
            ]);
        }

        if (! $balance instanceof BankAccountBalance) {
            $balance = new BankAccountBalance;
            $balance->bank_account_id = $account->id;
            $balance->currency_id = $currencyId;
            $balance->opening_balance = 0;
            $balance->save();
            $available = self::money($balance->current_balance);
        }

        $balance->current_balance = $add
            ? self::money((float) $available + (float) $amount)
            : self::money((float) $available - (float) $amount);
        $balance->save();
    }

    private static function money(mixed $value): string
    {
        return number_format((float) str_replace([',', ' '], '', (string) $value), 3, '.', '');
    }

    private static function exceeds(string $amount, string $available): bool
    {
        return round((float) $amount, 3) > round((float) $available, 3);
    }
}
