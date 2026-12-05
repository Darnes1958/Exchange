<?php

namespace App\Services;

use App\Enums\BankTransferMethod;
use App\Enums\DailyMovementKind;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankTransfer;
use App\Models\Currency;
use App\Models\User;
use App\Models\WorkDay;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankTransferService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function post(array $data, ?User $user): BankTransfer
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new BankTransfer)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): BankTransfer {
            $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

            if (! $workDay instanceof WorkDay) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'لا يمكن التحويل بين الحسابات قبل افتتاح العمل اليومي.',
                ]);
            }

            $fromId = (int) ($data['from_bank_account_id'] ?? 0);
            $toId = (int) ($data['to_bank_account_id'] ?? 0);

            if ($fromId !== 0 && $fromId === $toId) {
                throw ValidationException::withMessages([
                    'to_bank_account_id' => 'لا يمكن التحويل إلى نفس الحساب.',
                ]);
            }

            $locked = [];

            foreach (collect([$fromId, $toId])->filter()->unique()->sort()->all() as $id) {
                $field = (int) $id === $fromId ? 'from_bank_account_id' : 'to_bank_account_id';
                $locked[(int) $id] = BankAccount::assertUsableLocal(
                    $id,
                    $field,
                    $field === 'from_bank_account_id'
                        ? 'اختر حساباً مصرفياً نشطاً للتحويل منه.'
                        : 'اختر حساباً مصرفياً نشطاً للتحويل إليه.',
                );
            }

            $from = $locked[$fromId] ?? null;
            $to = $locked[$toId] ?? null;

            if (! $from instanceof BankAccount || ! $to instanceof BankAccount) {
                throw ValidationException::withMessages([
                    'from_bank_account_id' => 'حدد الحسابين.',
                ]);
            }

            $currency = Currency::query()->find($data['currency_id'] ?? null);

            if (! $currency instanceof Currency || ! $currency->is_active || ! $from->allowsCurrency($currency) || ! $to->allowsCurrency($currency)) {
                throw ValidationException::withMessages([
                    'currency_id' => 'اختر عملة مقبولة في الحسابين.',
                ]);
            }

            $method = $data['method'] instanceof BankTransferMethod
                ? $data['method']
                : BankTransferMethod::tryFrom((string) ($data['method'] ?? ''));

            if (! $method instanceof BankTransferMethod) {
                throw ValidationException::withMessages([
                    'method' => 'حدد صكاً أو تحويلاً إلكترونياً.',
                ]);
            }

            $checkNumber = $method === BankTransferMethod::Check
                ? self::checkNumber($data['check_number'] ?? null)
                : null;

            if ($checkNumber !== null && BankTransfer::query()
                ->where('from_bank_account_id', $from->id)
                ->where('check_number', $checkNumber)
                ->exists()) {
                throw ValidationException::withMessages([
                    'check_number' => 'رقم الصك مستخدم من قبل على هذا الحساب.',
                ]);
            }

            $amount = self::money($data['amount'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'أدخل مبلغاً أكبر من صفر.',
                ]);
            }

            $date = $data['transfer_date'] ?? null;

            if (blank($date)) {
                throw ValidationException::withMessages([
                    'transfer_date' => 'حدد تاريخ التحويل.',
                ]);
            }

            self::move($from, $currency->id, $amount, false);
            self::move($to, $currency->id, $amount, true);

            $transfer = BankTransfer::query()->create([
                'from_bank_account_id' => $from->id,
                'to_bank_account_id' => $to->id,
                'currency_id' => $currency->id,
                'transfer_date' => $date,
                'amount' => $amount,
                'method' => $method,
                'check_number' => $checkNumber,
                'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
                'user_id' => $user?->id,
                'user_name' => $user?->name,
            ]);

            if ($user instanceof User) {
                $transfer->load('currency');
                DailyMovementService::recordManager(
                    $workDay,
                    $user,
                    $transfer,
                    DailyMovementKind::BankTransfer,
                    'تحويل مصرفي — '.strtoupper((string) $currency->code).' '.Numbers::format($amount, 3),
                    $amount,
                );
            }

            return $transfer;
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
                'amount' => 'رصيد الحساب من '.$account->label().' هو '.Numbers::format($available, 3).' ولا يكفي للتحويل.',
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

    private static function checkNumber(mixed $value): ?string
    {
        $number = trim((string) $value);

        return $number === '' ? null : $number;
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
