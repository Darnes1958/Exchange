<?php

namespace App\Services;

use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Enums\VisaCardEventType;
use App\Enums\VisaCardSettlement;
use App\Enums\VisaCardStage;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\VisaBank;
use App\Models\VisaBankBranch;
use App\Models\VisaCard;
use App\Models\VisaCardEvent;
use App\Models\VisaCardHolder;
use App\Models\VisaSupplier;
use App\Models\WorkDay;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VisaCardService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function purchase(array $data, ?User $user): VisaCard
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaCard)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): VisaCard {
            [$user, $workDay, $vault] = self::cashierContext($user, 'لا يمكن شراء بطاقة قبل افتتاح العمل اليومي.');
            $bank = self::bank($data['visa_bank_id'] ?? null);
            $supplier = self::supplier($data['visa_supplier_id'] ?? null);
            $holder = self::holder($data);
            $cardNumber = self::cardNumber($data['card_number'] ?? '');
            $purchasePrice = self::money($data['purchase_price'] ?? 0);
            $purchaseUsd = self::money($data['purchase_usd_balance'] ?? 0);
            $account = trim((string) ($data['account_number'] ?? ''));
            $settlement = self::settlement($data['settlement'] ?? VisaCardSettlement::Cash->value);
            $payBank = $settlement === VisaCardSettlement::Bank
                ? self::localBank($data['bank_account_id'] ?? null)
                : null;

            if ((float) $purchasePrice <= 0) {
                throw ValidationException::withMessages([
                    'purchase_price' => 'أدخل سعر شراء أكبر من صفر.',
                ]);
            }

            if ((float) $purchaseUsd < 0) {
                throw ValidationException::withMessages([
                    'purchase_usd_balance' => 'رصيد البطاقة لا يكون سالباً.',
                ]);
            }

            if ($account === '') {
                throw ValidationException::withMessages([
                    'account_number' => 'أدخل رقم الحساب.',
                ]);
            }

            $paidAmount = self::resolvePurchasePaidAmount($supplier, $purchasePrice, $data['paid_amount'] ?? null);

            $branch = self::branch($bank, $data['visa_bank_branch_id'] ?? null);

            $stage = (float) $purchaseUsd > 0 ? VisaCardStage::Loaded : VisaCardStage::New;

            self::payLyd($vault, $paidAmount, $settlement, $payBank, false, 'paid_amount');

            $card = new VisaCard([
                'code' => self::uniqueCode(),
                'visa_bank_id' => $bank->id,
                'visa_bank_branch_id' => $branch->id,
                'account_number' => $account,
                'card_number' => $cardNumber,
                'holder_name' => $holder->name,
                'holder_identity' => $holder->identity,
                'holder_phone' => $holder->phone,
                'national_id' => $holder->national_id,
                'visa_supplier_id' => $supplier->id,
                'purchase_usd_balance' => $purchaseUsd,
                'usd_balance' => $purchaseUsd,
                'purchase_price' => $purchasePrice,
                'paid_amount' => $paidAmount,
                'purchase_settlement' => $settlement,
                'purchase_bank_account_id' => $payBank?->id,
                'total_cost' => $purchasePrice,
                'stage' => $stage,
                'work_day_id' => $workDay->id,
                'cashier_vault_id' => $vault->id,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'notes' => self::notes($data['notes'] ?? null),
            ]);
            $card->save();

            VisaSupplierVoucherService::recordPurchasePayment(
                $card,
                $supplier,
                $purchasePrice,
                $paidAmount,
                $settlement,
                $payBank,
                $user,
                $workDay,
                $vault,
            );

            self::event($card, $user, $workDay, $vault, [
                'type' => VisaCardEventType::Purchase,
                'stage' => $stage,
                'event_date' => $workDay->work_date?->toDateString() ?? now()->toDateString(),
                'lyd_amount' => $paidAmount,
                'usd_amount' => $purchaseUsd,
                'settlement' => $settlement,
                'bank_account_id' => $payBank?->id,
            ]);

            return $card;
        });
    }

    public static function cancel(VisaCard $card, ?User $user): VisaCard
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaCard)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($card, $user): VisaCard {
            [$user, $workDay, $vault] = self::cashierContext($user, 'لا يمكن إلغاء البطاقة قبل افتتاح العمل اليومي.');
            $locked = VisaCard::query()->lockForUpdate()->find($card->id);

            if (! $locked instanceof VisaCard || $locked->stage === VisaCardStage::Cancelled) {
                throw ValidationException::withMessages([
                    'stage' => 'البطاقة ملغاة.',
                ]);
            }

            if ($locked->isReturned()) {
                throw ValidationException::withMessages([
                    'stage' => 'البطاقة المرجعة لا تُلغى ولا تُتابَع.',
                ]);
            }

            if ((int) $locked->work_day_id !== (int) $workDay->id || (int) $locked->user_id !== (int) $user->id || (int) $locked->cashier_vault_id !== (int) $vault->id) {
                throw ValidationException::withMessages([
                    'stage' => 'الإلغاء لصراف البطاقة وفي يوم عملها المفتوح فقط.',
                ]);
            }

            $events = $locked->events()->lockForUpdate()->get();
            $onlyPurchase = $events->count() === 1
                && ($events->first()?->type === VisaCardEventType::Purchase);

            if (! $onlyPurchase) {
                throw ValidationException::withMessages([
                    'stage' => 'لا يمكن إلغاء البطاقة بعد تسجيل حركة لاحقة. الإلغاء متاح لشراء البطاقة فقط قبل المطابقة أو الإيداع أو البيع.',
                ]);
            }

            $refund = self::money($locked->paid_amount ?? $locked->purchase_price);
            $refundSettlement = $locked->purchase_settlement instanceof VisaCardSettlement
                ? $locked->purchase_settlement
                : VisaCardSettlement::Cash;
            $refundBank = $refundSettlement === VisaCardSettlement::Bank && filled($locked->purchase_bank_account_id)
                ? self::localBank($locked->purchase_bank_account_id)
                : null;

            self::payLyd($vault, $refund, $refundSettlement, $refundBank, true, 'paid_amount');
            VisaSupplierVoucherService::reversePurchasePayment($locked);
            $locked->stage = VisaCardStage::Cancelled;
            $locked->save();

            self::event($locked, $user, $workDay, $vault, [
                'type' => VisaCardEventType::Cancel,
                'stage' => VisaCardStage::Cancelled,
                'event_date' => $workDay->work_date?->toDateString() ?? now()->toDateString(),
                'lyd_amount' => $refund,
                'usd_amount' => $locked->usd_balance,
                'settlement' => $refundSettlement,
                'bank_account_id' => $refundBank?->id,
            ]);

            return $locked;
        });
    }

    /**
     * بدل فاقد: رسوم تُضاف للتكلفة في أي مرحلة دون تغيير تسلسل البطاقة.
     *
     * @param  array<string, mixed>  $data
     */
    public static function chargeLostFee(VisaCard $card, array $data, ?User $user): VisaCard
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaCard)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($card, $data, $user): VisaCard {
            [$user, $workDay, $vault] = self::cashierContext($user, 'لا يمكن تسجيل بدل فاقد قبل افتتاح العمل اليومي.');
            $locked = self::lockedForLostFee($card);
            $amount = self::money($data['lyd_amount'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'lyd_amount' => 'أدخل مبلغ بدل الفاقد أكبر من صفر.',
                ]);
            }

            self::payLyd($vault, $amount, VisaCardSettlement::Cash, null, false, 'lyd_amount');
            $locked->total_cost = self::money((float) $locked->total_cost + (float) $amount);
            $locked->save();

            self::event($locked, $user, $workDay, $vault, [
                'type' => VisaCardEventType::LostFee,
                'stage' => $locked->stage,
                'event_date' => self::eventDate($data['event_date'] ?? null),
                'lyd_amount' => $amount,
                'settlement' => VisaCardSettlement::Cash,
                'notes' => self::notes($data['notes'] ?? null),
            ]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function match(VisaCard $card, array $data, ?User $user): VisaCard
    {
        return self::advance($card, $user, VisaCardStage::New, VisaCardStage::Matching, VisaCardEventType::Matching, $data, false, false);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function reserve(VisaCard $card, array $data, ?User $user): VisaCard
    {
        return self::advance($card, $user, VisaCardStage::Matching, VisaCardStage::Reserved, VisaCardEventType::Reservation, $data, true, false);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function deposit(VisaCard $card, array $data, ?User $user): VisaCard
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaCard)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($card, $data, $user): VisaCard {
            [$user, $workDay, $vault] = self::cashierContext($user, 'لا يمكن إيداع البطاقة قبل افتتاح العمل اليومي.');
            $locked = self::lockedOpen($card);

            if ($locked->stage !== VisaCardStage::Reserved) {
                throw ValidationException::withMessages([
                    'stage' => 'الإيداع بعد مرحلة الحجز فقط.',
                ]);
            }

            $amount = self::money($data['lyd_amount'] ?? 0);
            $loadedUsd = self::money($data['usd_amount'] ?? 0);
            $settlement = self::settlement($data['settlement'] ?? VisaCardSettlement::Cash->value);
            $bank = $settlement === VisaCardSettlement::Bank
                ? self::localBank($data['bank_account_id'] ?? null)
                : null;

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'lyd_amount' => 'أدخل مبلغ الإيداع أكبر من صفر.',
                ]);
            }

            if ((float) $loadedUsd <= 0) {
                throw ValidationException::withMessages([
                    'usd_amount' => 'أدخل القيمة المعبأة بالدولار.',
                ]);
            }

            self::payLyd($vault, $amount, $settlement, $bank, false, 'lyd_amount');

            $locked->stage = VisaCardStage::Deposited;
            $locked->total_cost = self::money((float) $locked->total_cost + (float) $amount);
            $locked->usd_balance = self::money((float) $locked->usd_balance + (float) $loadedUsd);
            $locked->save();

            self::event($locked, $user, $workDay, $vault, [
                'type' => VisaCardEventType::Deposit,
                'stage' => VisaCardStage::Deposited,
                'event_date' => self::eventDate($data['event_date'] ?? null),
                'lyd_amount' => $amount,
                'usd_amount' => $loadedUsd,
                'settlement' => $settlement,
                'bank_account_id' => $bank?->id,
                'notes' => self::notes($data['notes'] ?? null),
            ]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function sell(VisaCard $card, array $data, ?User $user): VisaCard
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaCard)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($card, $data, $user): VisaCard {
            [$user, $workDay, $vault] = self::cashierContext($user, 'لا يمكن بيع البطاقة قبل افتتاح العمل اليومي.');
            $locked = self::lockedOpen($card);
            $price = self::money($data['sale_price'] ?? 0);
            $soldTo = trim((string) ($data['sold_to'] ?? ''));
            $settlement = self::settlement($data['settlement'] ?? VisaCardSettlement::Cash->value);
            $bank = $settlement === VisaCardSettlement::Bank
                ? self::localBank($data['bank_account_id'] ?? null)
                : null;

            if ($soldTo === '') {
                throw ValidationException::withMessages([
                    'sold_to' => 'أدخل اسم من بيعت له البطاقة.',
                ]);
            }

            if ((float) $price <= 0) {
                throw ValidationException::withMessages([
                    'sale_price' => 'أدخل سعر البيع أكبر من صفر.',
                ]);
            }

            $profit = self::money((float) $price - (float) $locked->total_cost);

            self::payLyd($vault, $price, $settlement, $bank, true, 'sale_price');

            $locked->stage = VisaCardStage::Sold;
            $locked->sold_to = $soldTo;
            $locked->sale_price = $price;
            $locked->profit = $profit;
            $locked->sold_at = now();
            $locked->save();

            self::event($locked, $user, $workDay, $vault, [
                'type' => VisaCardEventType::Sale,
                'stage' => VisaCardStage::Sold,
                'event_date' => self::eventDate($data['event_date'] ?? null),
                'lyd_amount' => $price,
                'settlement' => $settlement,
                'bank_account_id' => $bank?->id,
                'sold_to' => $soldTo,
                'profit' => $profit,
                'notes' => self::notes($data['notes'] ?? null),
            ]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function withdraw(VisaCard $card, array $data, ?User $user): VisaCard
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaCard)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($card, $data, $user): VisaCard {
            [$user, $workDay, $vault] = self::cashierContext($user, 'لا يمكن سحب البطاقة قبل افتتاح العمل اليومي.');
            $locked = self::lockedOpen($card);
            $amount = self::money($locked->usd_balance);
            $commission = self::money($data['commission'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'commission' => 'لا رصيد دولار على البطاقة للسحب.',
                ]);
            }

            if ((float) $commission < 0 || (float) $commission >= (float) $amount) {
                throw ValidationException::withMessages([
                    'commission' => 'العمولة لا تتجاوز قيمة السحب ولا تكون سالبة.',
                ]);
            }

            $net = self::money((float) $amount - (float) $commission);

            if ((float) $net <= 0) {
                throw ValidationException::withMessages([
                    'commission' => 'صافي الدولار بعد العمولة يجب أن يكون أكبر من صفر.',
                ]);
            }

            $unitCost = self::rate((float) $locked->total_cost / (float) $net);
            self::addUsdToMainVault($vault, $net, $unitCost);

            $locked->stage = VisaCardStage::Withdrawn;
            $locked->usd_balance = '0.000';
            $locked->withdraw_amount = $amount;
            $locked->withdraw_commission = $commission;
            $locked->withdraw_net = $net;
            $locked->usd_unit_cost = $unitCost;
            $locked->withdrawn_at = now();
            $locked->save();

            self::event($locked, $user, $workDay, $vault, [
                'type' => VisaCardEventType::Withdrawal,
                'stage' => VisaCardStage::Withdrawn,
                'event_date' => self::eventDate($data['event_date'] ?? null),
                'usd_amount' => $amount,
                'commission' => $commission,
                'net_usd' => $net,
                'notes' => self::notes($data['notes'] ?? null),
            ]);

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function advance(
        VisaCard $card,
        ?User $user,
        VisaCardStage $from,
        VisaCardStage $to,
        VisaCardEventType $type,
        array $data,
        bool $amountRequired,
        bool $allowBank,
    ): VisaCard {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new VisaCard)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($card, $user, $from, $to, $type, $data, $amountRequired, $allowBank): VisaCard {
            [$user, $workDay, $vault] = self::cashierContext($user, 'لا يمكن متابعة البطاقة قبل افتتاح العمل اليومي.');
            $locked = self::lockedOpen($card);

            if ($locked->stage !== $from) {
                throw ValidationException::withMessages([
                    'stage' => 'لا يمكن الانتقال إلى '.$to->label().' من المرحلة الحالية.',
                ]);
            }

            $amount = self::money($data['lyd_amount'] ?? 0);

            if ($amountRequired && (float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'lyd_amount' => 'أدخل المبلغ أكبر من صفر.',
                ]);
            }

            if ((float) $amount < 0) {
                throw ValidationException::withMessages([
                    'lyd_amount' => 'المبلغ لا يكون سالباً.',
                ]);
            }

            $settlement = $allowBank
                ? self::settlement($data['settlement'] ?? VisaCardSettlement::Cash->value)
                : VisaCardSettlement::Cash;
            $bank = $settlement === VisaCardSettlement::Bank
                ? self::localBank($data['bank_account_id'] ?? null)
                : null;

            if ((float) $amount > 0) {
                self::payLyd($vault, $amount, $settlement, $bank, false, 'lyd_amount');
                $locked->total_cost = self::money((float) $locked->total_cost + (float) $amount);
            }

            $locked->stage = $to;
            $locked->save();

            self::event($locked, $user, $workDay, $vault, [
                'type' => $type,
                'stage' => $to,
                'event_date' => self::eventDate($data['event_date'] ?? null),
                'lyd_amount' => $amount,
                'settlement' => $settlement,
                'bank_account_id' => $bank?->id,
                'notes' => self::notes($data['notes'] ?? null),
            ]);

            return $locked;
        });
    }

    /**
     * @return array{0: User, 1: WorkDay, 2: CashierVault}
     */
    private static function cashierContext(?User $user, string $closedMessage): array
    {
        if (! $user instanceof User || $user->role !== UserRole::Cashier) {
            throw ValidationException::withMessages([
                'stage' => 'بطاقات الفيزا من صلاحية الصراف فقط.',
            ]);
        }

        $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

        if (! $workDay instanceof WorkDay) {
            throw ValidationException::withMessages([
                'stage' => $closedMessage,
            ]);
        }

        $vault = CashierVault::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if (! $vault instanceof CashierVault) {
            throw ValidationException::withMessages([
                'stage' => 'لا توجد عهدة نشطة لهذا الصراف.',
            ]);
        }

        return [$user, $workDay, $vault];
    }

    private static function lockedOpen(VisaCard $card): VisaCard
    {
        $locked = VisaCard::query()->lockForUpdate()->find($card->id);

        if (! $locked instanceof VisaCard || ! ($locked->stage instanceof VisaCardStage) || ! $locked->stage->isOpen()) {
            throw ValidationException::withMessages([
                'stage' => 'البطاقة المباعة أو المسحوبة لا تُتابَع.',
            ]);
        }

        if ($locked->isReturned()) {
            throw ValidationException::withMessages([
                'stage' => 'البطاقة المرجعة لا تُتابَع ولا تُجرى عليها أي عمليات.',
            ]);
        }

        return $locked;
    }

    private static function lockedForLostFee(VisaCard $card): VisaCard
    {
        $locked = VisaCard::query()->lockForUpdate()->find($card->id);

        if (! $locked instanceof VisaCard || $locked->stage === VisaCardStage::Cancelled) {
            throw ValidationException::withMessages([
                'stage' => 'لا يمكن تسجيل بدل فاقد على بطاقة ملغاة.',
            ]);
        }

        if ($locked->isReturned()) {
            throw ValidationException::withMessages([
                'stage' => 'البطاقة المرجعة لا تُجرى عليها أي عمليات.',
            ]);
        }

        return $locked;
    }

    private static function uniqueCode(): string
    {
        for ($i = 0; $i < 80; $i++) {
            $code = chr(random_int(65, 90)).str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);

            if (! VisaCard::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw ValidationException::withMessages([
            'code' => 'تعذر توليد كود فريد للبطاقة.',
        ]);
    }

    private static function cardNumber(mixed $value): string
    {
        $number = preg_replace('/\D+/', '', (string) $value) ?? '';

        if (strlen($number) !== 16) {
            throw ValidationException::withMessages([
                'card_number' => 'رقم البطاقة 16 رقماً.',
            ]);
        }

        if (VisaCard::query()->where('card_number', $number)->exists()) {
            throw ValidationException::withMessages([
                'card_number' => 'رقم البطاقة مسجّل مسبقاً.',
            ]);
        }

        return $number;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function holder(array $data): VisaCardHolder
    {
        $nationalId = trim((string) ($data['national_id'] ?? ''));
        $phone = trim((string) ($data['holder_phone'] ?? ''));
        $name = trim((string) ($data['holder_name'] ?? ''));
        $identity = trim((string) ($data['holder_identity'] ?? ''));

        if ($nationalId === '' || $phone === '' || $name === '' || $identity === '') {
            throw ValidationException::withMessages([
                'national_id' => 'أدخل الاسم والإثبات والهاتف والرقم الوطني.',
            ]);
        }

        $byNational = VisaCardHolder::query()->where('national_id', $nationalId)->lockForUpdate()->first();
        $byPhone = VisaCardHolder::query()->where('phone', $phone)->lockForUpdate()->first();

        if ($byNational instanceof VisaCardHolder && $byPhone instanceof VisaCardHolder && (int) $byNational->id !== (int) $byPhone->id) {
            throw ValidationException::withMessages([
                'holder_phone' => 'هذا الهاتف مربوط برقم وطني آخر.',
            ]);
        }

        if ($byPhone instanceof VisaCardHolder && ! $byNational instanceof VisaCardHolder) {
            throw ValidationException::withMessages([
                'holder_phone' => 'هذا الهاتف مربوط بالرقم الوطني '.$byPhone->national_id.'.',
            ]);
        }

        $holder = $byNational instanceof VisaCardHolder ? $byNational : new VisaCardHolder;
        $holder->national_id = $nationalId;
        $holder->phone = $phone;
        $holder->name = $name;
        $holder->identity = $identity;
        $holder->save();

        return $holder;
    }

    private static function bank(mixed $id): VisaBank
    {
        $bank = VisaBank::query()->lockForUpdate()->find($id);

        if (! $bank instanceof VisaBank || ! $bank->is_active) {
            throw ValidationException::withMessages([
                'visa_bank_id' => 'حدد مصرف البطاقة.',
            ]);
        }

        return $bank;
    }

    private static function branch(VisaBank $bank, mixed $id): VisaBankBranch
    {
        $branch = VisaBankBranch::query()
            ->whereKey($id)
            ->where('visa_bank_id', $bank->id)
            ->first();

        if (! $branch instanceof VisaBankBranch || ! $branch->is_active) {
            throw ValidationException::withMessages([
                'visa_bank_branch_id' => 'اختر فرعاً تابعاً للمصرف.',
            ]);
        }

        return $branch;
    }

    private static function supplier(mixed $id): VisaSupplier
    {
        $supplier = VisaSupplier::query()->find($id);

        if (! $supplier instanceof VisaSupplier) {
            throw ValidationException::withMessages([
                'visa_supplier_id' => 'حدد الزبون مورد البطاقة.',
            ]);
        }

        return $supplier;
    }

    private static function resolvePurchasePaidAmount(VisaSupplier $supplier, string $purchasePrice, mixed $paidRaw): string
    {
        if ($supplier->is_general) {
            return $purchasePrice;
        }

        $paid = self::money($paidRaw ?? 0);

        if ((float) $paid <= 0) {
            throw ValidationException::withMessages([
                'paid_amount' => 'أدخل المبلغ المدفوع أكبر من صفر.',
            ]);
        }

        if (self::exceeds($paid, $purchasePrice)) {
            throw ValidationException::withMessages([
                'paid_amount' => 'المدفوع لا يتجاوز ثمن البطاقة '.$purchasePrice.'.',
            ]);
        }

        return $paid;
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

    private static function payLyd(CashierVault $vault, string $amount, VisaCardSettlement $settlement, ?BankAccount $bank, bool $add, string $errorKey): void
    {
        if ((float) $amount === 0.0) {
            return;
        }

        $lyd = self::lyd();

        if ($settlement === VisaCardSettlement::Bank) {
            if (! $bank instanceof BankAccount) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'اختر مصرفاً محلياً نشطاً.',
                ]);
            }

            self::changeBankLyd($bank, (int) $lyd->id, $amount, $add);

            return;
        }

        self::changeCashierBalance($vault, (int) $lyd->id, $amount, $add, $errorKey);
    }

    private static function addUsdToMainVault(CashierVault $cashierVault, string $quantity, string $unitCost): void
    {
        $usd = Currency::query()->where('code', 'USD')->first();

        if (! $usd instanceof Currency) {
            throw ValidationException::withMessages([
                'commission' => 'الدولار الأمريكي غير معرّف.',
            ]);
        }

        $mainVault = MainVault::query()
            ->where('branch_id', $cashierVault->branch_id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if (! $mainVault instanceof MainVault) {
            throw ValidationException::withMessages([
                'commission' => 'لا توجد خزينة رئيسية نشطة لفرع الصراف.',
            ]);
        }

        $balance = MainVaultBalance::query()
            ->where('main_vault_id', $mainVault->id)
            ->where('currency_id', $usd->id)
            ->lockForUpdate()
            ->first();

        if (! $balance instanceof MainVaultBalance) {
            $balance = new MainVaultBalance;
            $balance->main_vault_id = $mainVault->id;
            $balance->currency_id = $usd->id;
            $balance->opening_balance = 0;
            $balance->save();
        }

        $balance->applyPurchaseCost($quantity, $unitCost);
        $balance->setCurrentBalance(self::money((float) $balance->current_balance + (float) $quantity));
        $balance->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function event(VisaCard $card, User $user, WorkDay $workDay, CashierVault $vault, array $attributes): void
    {
        $event = new VisaCardEvent($attributes);
        $event->visa_card_id = $card->id;
        $event->work_day_id = $workDay->id;
        $event->cashier_vault_id = $vault->id;
        $event->user_id = $user->id;
        $event->user_name = $user->name;
        $event->save();

        $type = $event->type instanceof VisaCardEventType
            ? $event->type
            : VisaCardEventType::tryFrom((string) $event->type);
        $kind = $type instanceof VisaCardEventType
            ? DailyMovementKind::forVisa($type)
            : DailyMovementKind::VisaPurchase;
        $amount = (float) ($event->lyd_amount ?? 0) > 0
            ? $event->lyd_amount
            : $event->usd_amount;

        DailyMovementService::recordCashier(
            $workDay,
            $user,
            $vault,
            $card,
            $kind,
            $kind->label().' — '.$card->code,
            $amount,
        );
    }

    private static function eventDate(mixed $value): string
    {
        if ($value instanceof Carbon) {
            return $value->toDateString();
        }

        $date = trim((string) $value);

        return $date !== '' ? $date : now()->toDateString();
    }

    private static function notes(mixed $value): ?string
    {
        $notes = trim((string) $value);

        return $notes === '' ? null : $notes;
    }

    private static function lyd(): Currency
    {
        $lyd = Currency::query()->where('code', 'LYD')->first();

        if (! $lyd instanceof Currency) {
            throw ValidationException::withMessages([
                'purchase_price' => 'الدينار الليبي غير معرّف.',
            ]);
        }

        return $lyd;
    }

    private static function changeCashierBalance(CashierVault $vault, int $currencyId, string $amount, bool $add, string $errorKey): void
    {
        $balance = CashierVaultBalance::query()
            ->where('cashier_vault_id', $vault->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $add && self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                $errorKey => 'رصيد عهدة الصراف من الدينار هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }

        if (! $balance instanceof CashierVaultBalance) {
            $balance = new CashierVaultBalance;
            $balance->cashier_vault_id = $vault->id;
            $balance->currency_id = $currencyId;
            $balance->current_balance = '0.000';
        }

        $balance->current_balance = $add
            ? self::money((float) $available + (float) $amount)
            : self::money((float) $available - (float) $amount);
        $balance->save();
    }

    private static function changeBankLyd(BankAccount $account, int $lydId, string $amount, bool $add): void
    {
        $balance = BankAccountBalance::query()
            ->where('bank_account_id', $account->id)
            ->where('currency_id', $lydId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $add && self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'رصيد المصرف المحلي من الدينار هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }

        if (! $balance instanceof BankAccountBalance) {
            $balance = new BankAccountBalance;
            $balance->bank_account_id = $account->id;
            $balance->currency_id = $lydId;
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
        if (is_string($value)) {
            $value = str_replace([',', ' '], '', $value);
        }

        return number_format((float) $value, 3, '.', '');
    }

    private static function rate(mixed $value): string
    {
        if (is_string($value)) {
            $value = str_replace([',', ' '], '', $value);
        }

        return number_format((float) $value, 6, '.', '');
    }

    private static function exceeds(string $amount, string $available): bool
    {
        return round((float) $amount, 3) > round((float) $available, 3);
    }
}
