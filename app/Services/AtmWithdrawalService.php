<?php

namespace App\Services;

use App\Enums\AtmAssigneeType;
use App\Enums\AtmWithdrawalStatus;
use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Models\AtmBankAccount;
use App\Models\AtmBankAccountBalance;
use App\Models\AtmBankFee;
use App\Models\AtmCashDelivery;
use App\Models\AtmExternalAccount;
use App\Models\AtmExternalAccountBalance;
use App\Models\AtmExternalFunding;
use App\Models\AtmMachine;
use App\Models\AtmOfficeSettlement;
use App\Models\AtmWithdrawal;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\ExternalOffice;
use App\Models\ExternalOfficeBalance;
use App\Models\User;
use App\Models\WorkDay;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AtmWithdrawalService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function postWithdrawal(array $data, ?User $user): AtmWithdrawal
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new AtmWithdrawal)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): AtmWithdrawal {
            $workDay = self::openWorkDay();
            $machine = AtmMachine::query()->lockForUpdate()->find($data['atm_machine_id'] ?? null);

            if (! $machine instanceof AtmMachine || ! $machine->is_active) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'اختر ماكينة سحب نشطة.',
                ]);
            }

            if ($user instanceof User && ! $user->canAccessAtmMachineBranch($machine->branch_id)) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'هذه الماكينة خارج فرعك.',
                ]);
            }

            $account = AtmBankAccount::assertUsable($machine->atm_bank_account_id, 'atm_machine_id');

            $usd = self::usd();
            $lyd = self::money($data['lyd_amount'] ?? 0);
            $rate = self::rate($data['rate'] ?? 0);
            $ourFeeRate = self::percent($data['our_fee_rate'] ?? 0);

            if ((float) $lyd <= 0) {
                throw ValidationException::withMessages([
                    'lyd_amount' => 'أدخل إجمالي السحب بالدينار أكبر من صفر.',
                ]);
            }

            if ((float) $rate <= 0) {
                throw ValidationException::withMessages([
                    'rate' => 'أدخل سعر التحويل أكبر من صفر.',
                ]);
            }

            if ((float) $ourFeeRate < 0) {
                throw ValidationException::withMessages([
                    'our_fee_rate' => 'عمولتنا لا يمكن أن تكون سالبة.',
                ]);
            }

            $figures = self::figures($lyd, $rate, $ourFeeRate, (string) $machine->bank_fee_rate);
            $assignee = self::resolveAssignee($data, $machine);
            $dayNumber = self::nextDayNumber($workDay);

            self::creditBank($account, (int) $usd->id, $figures['usd_amount']);

            $closesOnPost = $assignee['type'] === AtmAssigneeType::ExternalOffice;

            if ($assignee['type'] === AtmAssigneeType::ExternalOffice) {
                $office = ExternalOffice::query()->lockForUpdate()->find($assignee['external_office_id']);

                if (! $office instanceof ExternalOffice || ! $office->is_active) {
                    throw ValidationException::withMessages([
                        'external_office_id' => 'المكتب الخارجي المستلم غير نشط.',
                    ]);
                }

                self::recordOfficeLiability($office, (int) $usd->id, $figures['net_payable_usd']);
            } else {
                self::creditMachineBalance($machine, $figures['net_payable_usd']);
            }

            $withdrawal = AtmWithdrawal::query()->create([
                'work_day_id' => $workDay->id,
                'day_number' => $dayNumber,
                'atm_machine_id' => $machine->id,
                'atm_bank_account_id' => $account->id,
                'withdrawal_date' => $data['withdrawal_date'] ?? $workDay->work_date,
                'lyd_amount' => $figures['lyd_amount'],
                'rate' => $figures['rate'],
                'usd_amount' => $figures['usd_amount'],
                'our_fee_rate' => $figures['our_fee_rate'],
                'bank_fee_rate' => $figures['bank_fee_rate'],
                'our_fee_usd' => $figures['our_fee_usd'],
                'bank_fee_usd' => $figures['bank_fee_usd'],
                'net_payable_usd' => $figures['net_payable_usd'],
                'profit_usd' => $figures['profit_usd'],
                'payable_remaining_usd' => $closesOnPost ? '0.000' : $figures['net_payable_usd'],
                'assignee_type' => $assignee['type'],
                'branch_id' => $assignee['branch_id'],
                'external_office_id' => $assignee['external_office_id'],
                'status' => $closesOnPost ? AtmWithdrawalStatus::Settled : AtmWithdrawalStatus::Open,
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'notes' => $data['notes'] ?? null,
            ]);

            $movementBranchId = $assignee['branch_id'] ?? ($machine->branch_id ? (int) $machine->branch_id : null);

            self::recordMovement(
                $workDay,
                $user,
                $withdrawal,
                DailyMovementKind::AtmWithdrawal,
                $withdrawal->label().' — '.$machine->name.' USD '.$figures['usd_amount'],
                $figures['usd_amount'],
                $movementBranchId,
            );

            if ((float) $figures['bank_fee_usd'] > 0) {
                self::postBankFeeWithin(
                    $workDay,
                    $withdrawal,
                    $account,
                    $user,
                    $figures['bank_fee_usd'],
                    $movementBranchId,
                );
            }

            return $withdrawal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function deliverCash(AtmWithdrawal $withdrawal, array $data, ?User $user): AtmCashDelivery
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new AtmCashDelivery)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($withdrawal, $data, $user): AtmCashDelivery {
            $workDay = self::openWorkDay();
            $locked = AtmWithdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

            if (! $locked->settlesByCash()) {
                throw ValidationException::withMessages([
                    'amount_usd' => 'تسليم الكاش متاح لسحوبات فرعنا فقط.',
                ]);
            }

            $amount = self::money($data['amount_usd'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'amount_usd' => 'أدخل مبلغاً أكبر من صفر.',
                ]);
            }

            $vault = self::resolveCashierVault($data['cashier_vault_id'] ?? null, $user);
            $usd = self::usd();
            self::debitCashierVault($vault, (int) $usd->id, $amount);

            $machine = AtmMachine::query()->lockForUpdate()->find($locked->atm_machine_id);

            if ($machine instanceof AtmMachine) {
                self::debitMachineBalance($machine, $amount);
            }

            $delivery = AtmCashDelivery::query()->create([
                'atm_withdrawal_id' => $locked->id,
                'work_day_id' => $workDay->id,
                'cashier_vault_id' => $vault->id,
                'amount_usd' => $amount,
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'notes' => $data['notes'] ?? null,
            ]);

            self::reducePayable($locked, $amount);
            self::recordCashierOrManager(
                $workDay,
                $user,
                $vault,
                $delivery,
                DailyMovementKind::AtmCashDelivery,
                'دفع كاش دولار لزبون عام — '.$locked->label().' USD '.$amount,
                $amount,
            );

            return $delivery;
        });
    }

    /**
     * دفع كاش دولار من خزينة الصراف لزبون عام، خصماً من رصيد الماكينة (صافي السحوبات).
     * نقص رصيد الماكينة يُنبَّه فقط ولا يمنع الصرف؛ خزينة الصراف لا تُسالَب.
     *
     * @param  array<string, mixed>  $data
     * @return list<AtmCashDelivery>
     */
    public static function payCashFromMachine(array $data, ?User $user): array
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new AtmCashDelivery)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): array {
            $workDay = self::openWorkDay();
            $machine = AtmMachine::query()->lockForUpdate()->find($data['atm_machine_id'] ?? null);

            if (! $machine instanceof AtmMachine || ! $machine->is_active) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'اختر ماكينة سحب نشطة تابعة لفرعك.',
                ]);
            }

            if ($user instanceof User && ! $user->canAccessAtmMachineBranch($machine->branch_id)) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'هذه الماكينة خارج فرعك.',
                ]);
            }

            $amount = self::money($data['amount_usd'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'amount_usd' => 'أدخل مبلغاً أكبر من صفر.',
                ]);
            }

            $withdrawals = AtmWithdrawal::query()
                ->where('atm_machine_id', $machine->id)
                ->where('assignee_type', AtmAssigneeType::Branch->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($withdrawals->isEmpty()) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'لا توجد سحبات لفرعنا على هذه الماكينة للخصم منها.',
                ]);
            }

            $vault = self::resolveCashierVault($data['cashier_vault_id'] ?? null, $user);
            self::debitCashierVault($vault, (int) self::usd()->id, $amount);
            self::debitMachineBalance($machine, $amount);

            $targets = $withdrawals
                ->filter(fn (AtmWithdrawal $row): bool => (float) $row->payable_remaining_usd > 0.0005)
                ->values();

            if ($targets->isEmpty()) {
                $targets = collect([$withdrawals->last()]);
            }

            $left = (float) $amount;
            $deliveries = [];
            $notes = $data['notes'] ?? null;

            foreach ($targets as $index => $withdrawal) {
                if ($left <= 0.0005) {
                    break;
                }

                $isLast = $index === $targets->count() - 1;
                $slice = $isLast ? $left : min($left, (float) $withdrawal->payable_remaining_usd);

                if ($slice <= 0.0005) {
                    continue;
                }

                $sliceMoney = self::money($slice);
                $delivery = AtmCashDelivery::query()->create([
                    'atm_withdrawal_id' => $withdrawal->id,
                    'work_day_id' => $workDay->id,
                    'cashier_vault_id' => $vault->id,
                    'amount_usd' => $sliceMoney,
                    'user_id' => $user?->id,
                    'user_name' => $user?->name,
                    'notes' => $notes,
                ]);

                self::reducePayable($withdrawal, $sliceMoney);
                self::recordCashierOrManager(
                    $workDay,
                    $user,
                    $vault,
                    $delivery,
                    DailyMovementKind::AtmCashDelivery,
                    'دفع كاش دولار لزبون عام — '.$machine->name.' / '.$withdrawal->label().' USD '.$sliceMoney,
                    $sliceMoney,
                );

                $deliveries[] = $delivery;
                $left = round($left - $slice, 3);
            }

            return $deliveries;
        });
    }

    public static function machineBalance(AtmMachine $machine): string
    {
        return self::money($machine->current_balance ?? 0);
    }

    /** @deprecated استخدم machineBalance */
    public static function machineVirtualBalance(AtmMachine $machine): string
    {
        return self::machineBalance($machine);
    }

    /**
     * تحويل دولار من الحساب الخارجي الخاص بالماكينة إلى مكتب/شركة خارجية، خصماً من رصيد الماكينة.
     * يُسمح بالمكشوف على حساب الماكينة الخارجي؛ نقص رصيد الماكينة تنبيه فقط.
     *
     * @param  array<string, mixed>  $data
     * @return list<AtmOfficeSettlement>
     */
    public static function transferFromExternalToOffice(array $data, ?User $user): array
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new AtmOfficeSettlement)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): array {
            $workDay = self::openWorkDay();
            $machine = AtmMachine::query()->lockForUpdate()->find($data['atm_machine_id'] ?? null);

            if (! $machine instanceof AtmMachine || ! $machine->is_active) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'اختر ماكينة سحب نشطة تابعة لفرعك.',
                ]);
            }

            if ($user instanceof User && ! $user->canAccessAtmMachineBranch($machine->branch_id)) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'هذه الماكينة خارج فرعك.',
                ]);
            }

            $account = AtmExternalAccount::query()->lockForUpdate()->find($machine->atm_external_account_id);

            if (! $account instanceof AtmExternalAccount || ! $account->is_active) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'اربط الماكينة بحساب خارجي خاص بها أولاً.',
                ]);
            }

            $office = ExternalOffice::query()->lockForUpdate()->find($data['external_office_id'] ?? null);

            if (! $office instanceof ExternalOffice || ! $office->is_active) {
                throw ValidationException::withMessages([
                    'external_office_id' => 'اختر مكتباً أو شركة خارجية نشطة.',
                ]);
            }

            $amount = self::money($data['amount_usd'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'amount_usd' => 'أدخل مبلغاً أكبر من صفر.',
                ]);
            }

            $withdrawals = AtmWithdrawal::query()
                ->where('atm_machine_id', $machine->id)
                ->where('assignee_type', AtmAssigneeType::Branch->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($withdrawals->isEmpty()) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'لا توجد سحبات لفرعنا على هذه الماكينة للخصم منها.',
                ]);
            }

            $usd = self::usd();
            self::debitAtmExternalAccount($account, (int) $usd->id, $amount, allowOverdraft: true);
            self::debitMachineBalance($machine, $amount);
            self::payOfficeBalance($office, (int) $usd->id, $amount);

            $vault = self::resolveCashierVault($data['cashier_vault_id'] ?? null, $user);

            $targets = $withdrawals
                ->filter(fn (AtmWithdrawal $row): bool => (float) $row->payable_remaining_usd > 0.0005)
                ->values();

            if ($targets->isEmpty()) {
                $targets = collect([$withdrawals->last()]);
            }

            $left = (float) $amount;
            $settlements = [];
            $notes = $data['notes'] ?? null;

            foreach ($targets as $index => $withdrawal) {
                if ($left <= 0.0005) {
                    break;
                }

                $isLast = $index === $targets->count() - 1;
                $slice = $isLast ? $left : min($left, (float) $withdrawal->payable_remaining_usd);

                if ($slice <= 0.0005) {
                    continue;
                }

                $sliceMoney = self::money($slice);
                $settlement = AtmOfficeSettlement::query()->create([
                    'atm_withdrawal_id' => $withdrawal->id,
                    'work_day_id' => $workDay->id,
                    'external_office_id' => $office->id,
                    'atm_external_account_id' => $account->id,
                    'amount_usd' => $sliceMoney,
                    'user_id' => $user?->id,
                    'user_name' => $user?->name,
                    'notes' => $notes,
                ]);

                self::reducePayable($withdrawal, $sliceMoney);
                self::recordCashierOrManager(
                    $workDay,
                    $user,
                    $vault,
                    $settlement,
                    DailyMovementKind::AtmOfficeSettlement,
                    'تحويل دولار لمكتب خارجي — '.$machine->name.' / '.$office->name.' / '.$withdrawal->label().' USD '.$sliceMoney,
                    $sliceMoney,
                );

                $settlements[] = $settlement;
                $left = round($left - $slice, 3);
            }

            return $settlements;
        });
    }

    /**
     * تغذية الحساب الخارجي الخاص بالماكينة من حساب الماكينات المصرفي.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fundExternalAccount(array $data, ?User $user): AtmExternalFunding
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        $connection = (new AtmExternalFunding)->getConnectionName();

        return DB::connection($connection)->transaction(function () use ($data, $user): AtmExternalFunding {
            $workDay = self::openWorkDay();
            $machine = AtmMachine::query()->lockForUpdate()->find($data['atm_machine_id'] ?? null);

            if (! $machine instanceof AtmMachine || ! $machine->is_active) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'اختر ماكينة سحب نشطة تابعة لفرعك.',
                ]);
            }

            if ($user instanceof User && ! $user->canAccessAtmMachineBranch($machine->branch_id)) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'هذه الماكينة خارج فرعك.',
                ]);
            }

            $external = AtmExternalAccount::query()->lockForUpdate()->find($machine->atm_external_account_id);

            if (! $external instanceof AtmExternalAccount || ! $external->is_active) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'اربط الماكينة بحساب خارجي خاص بها أولاً.',
                ]);
            }

            $bank = AtmBankAccount::query()->lockForUpdate()->find($machine->atm_bank_account_id);

            if (! $bank instanceof AtmBankAccount || ! $bank->is_active) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'حساب الماكينات المصرفي للماكينة غير نشط.',
                ]);
            }

            $currency = Currency::query()->where('is_active', true)->find($data['currency_id'] ?? null);

            if (! $currency instanceof Currency
                || ! in_array(strtoupper($currency->code), AtmExternalAccount::CURRENCY_CODES, true)) {
                throw ValidationException::withMessages([
                    'currency_id' => 'اختر الدولار أو اليورو فقط.',
                ]);
            }

            $amount = self::money($data['amount'] ?? 0);

            if ((float) $amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'أدخل مبلغاً أكبر من صفر.',
                ]);
            }

            self::debitBank($bank, (int) $currency->id, $amount, 'amount');
            self::creditAtmExternalAccount($external, (int) $currency->id, $amount);

            $funding = AtmExternalFunding::query()->create([
                'work_day_id' => $workDay->id,
                'atm_machine_id' => $machine->id,
                'atm_bank_account_id' => $bank->id,
                'atm_external_account_id' => $external->id,
                'currency_id' => $currency->id,
                'amount' => $amount,
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'notes' => $data['notes'] ?? null,
            ]);

            self::recordFundingMovement(
                $workDay,
                $user,
                $funding,
                'تغذية حساب ماكينة خارجي — '.$machine->name.' / '.$currency->code.' '.$amount,
                $amount,
                $machine->branch_id ? (int) $machine->branch_id : null,
                $data['cashier_vault_id'] ?? null,
            );

            return $funding;
        });
    }

    private static function creditMachineBalance(AtmMachine $machine, string $amount): void
    {
        $machine->current_balance = self::money((float) ($machine->current_balance ?? 0) + (float) $amount);
        $machine->save();
    }

    private static function debitMachineBalance(AtmMachine $machine, string $amount): void
    {
        // يُسمح بالسالب؛ التنبيه للمستخدم فقط على شاشة الصرف.
        $machine->current_balance = self::money((float) ($machine->current_balance ?? 0) - (float) $amount);
        $machine->save();
    }

    private static function postBankFeeWithin(
        WorkDay $workDay,
        AtmWithdrawal $withdrawal,
        AtmBankAccount $account,
        ?User $user,
        string $amount,
        ?int $branchId,
    ): AtmBankFee {
        $usd = self::usd();
        self::debitBank($account, (int) $usd->id, $amount);

        $narrative = 'عمولة المصرف '.$withdrawal->label().' '.Numbers::format((float) $withdrawal->bank_fee_rate, 3).'%';

        $fee = AtmBankFee::query()->create([
            'atm_withdrawal_id' => $withdrawal->id,
            'work_day_id' => $workDay->id,
            'atm_bank_account_id' => $account->id,
            'fee_date' => $withdrawal->withdrawal_date ?? $workDay->work_date,
            'amount_usd' => $amount,
            'narrative' => $narrative,
            'user_id' => $user?->id,
            'user_name' => $user?->name,
        ]);

        self::recordMovement(
            $workDay,
            $user,
            $fee,
            DailyMovementKind::AtmBankFee,
            $narrative.' — USD '.$amount,
            $amount,
            $branchId,
        );

        return $fee;
    }

    /**
     * @return array{
     *     lyd_amount: string,
     *     rate: string,
     *     usd_amount: string,
     *     our_fee_rate: string,
     *     bank_fee_rate: string,
     *     our_fee_usd: string,
     *     bank_fee_usd: string,
     *     net_payable_usd: string,
     *     profit_usd: string
     * }
     */
    public static function figures(mixed $lydAmount, mixed $rate, mixed $ourFeeRate, mixed $bankFeeRate): array
    {
        $lyd = self::money($lydAmount);
        $fx = self::rate($rate);
        $our = self::percent($ourFeeRate);
        $bank = self::percent($bankFeeRate);
        $usd = self::money((float) $lyd / (float) $fx);
        $ourFee = self::money((float) $usd * (float) $our / 100);
        $bankFee = self::money((float) $usd * (float) $bank / 100);
        $net = self::money((float) $usd - (float) $ourFee);
        $profit = self::money((float) $ourFee - (float) $bankFee);

        return [
            'lyd_amount' => $lyd,
            'rate' => $fx,
            'usd_amount' => $usd,
            'our_fee_rate' => $our,
            'bank_fee_rate' => $bank,
            'our_fee_usd' => $ourFee,
            'bank_fee_usd' => $bankFee,
            'net_payable_usd' => $net,
            'profit_usd' => $profit,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: AtmAssigneeType, branch_id: int|null, external_office_id: int|null}
     */
    private static function resolveAssignee(array $data, AtmMachine $machine): array
    {
        if ($machine->forcesExternalOffice()) {
            return [
                'type' => AtmAssigneeType::ExternalOffice,
                'branch_id' => null,
                'external_office_id' => (int) $machine->external_office_id,
            ];
        }

        // بدون مكتب خارجي: المستفيد «فرعنا»، والصافي يُضاف لرصيد الماكينة ويُصرَف كاشاً لزبون عام.
        $branch = Branch::query()->where('is_active', true)->find($machine->branch_id);

        if (! $branch instanceof Branch) {
            throw ValidationException::withMessages([
                'atm_machine_id' => 'فرع الماكينة غير نشط أو غير محدد.',
            ]);
        }

        return [
            'type' => AtmAssigneeType::Branch,
            'branch_id' => (int) $branch->id,
            'external_office_id' => null,
        ];
    }

    private static function openWorkDay(): WorkDay
    {
        $workDay = WorkDay::query()->lockForUpdate()->where('status', WorkDayStatus::Open)->latest('id')->first();

        if (! $workDay instanceof WorkDay) {
            throw ValidationException::withMessages([
                'withdrawal_date' => 'لا يمكن تسجيل سحب الماكينة قبل افتتاح العمل اليومي.',
            ]);
        }

        return $workDay;
    }

    private static function usd(): Currency
    {
        $usd = Currency::query()->where('code', 'USD')->where('is_active', true)->first();

        if (! $usd instanceof Currency) {
            throw ValidationException::withMessages([
                'lyd_amount' => 'عملة الدولار غير معرّفة أو غير نشطة.',
            ]);
        }

        return $usd;
    }

    private static function reducePayable(AtmWithdrawal $withdrawal, string $amount): void
    {
        $remaining = self::money((float) $withdrawal->payable_remaining_usd - (float) $amount);
        $withdrawal->payable_remaining_usd = $remaining;

        if (abs((float) $remaining) <= 0.0005) {
            $withdrawal->payable_remaining_usd = '0.000';
            $withdrawal->status = AtmWithdrawalStatus::Settled;
        } elseif ((float) $remaining < 0) {
            $withdrawal->status = AtmWithdrawalStatus::Partial;
        } elseif (abs((float) $remaining - (float) $withdrawal->net_payable_usd) < 0.0005) {
            $withdrawal->status = AtmWithdrawalStatus::Open;
        } else {
            $withdrawal->status = AtmWithdrawalStatus::Partial;
        }

        $withdrawal->save();
    }

    private static function resolveCashierVault(mixed $vaultId, ?User $user): CashierVault
    {
        if ($user instanceof User && $user->role === UserRole::Cashier) {
            $vault = CashierVault::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $vault instanceof CashierVault) {
                throw ValidationException::withMessages([
                    'cashier_vault_id' => 'لا توجد خزينة صراف نشطة مرتبطة بالمستخدم.',
                ]);
            }

            return $vault;
        }

        $vault = CashierVault::query()->where('is_active', true)->lockForUpdate()->find($vaultId);

        if (! $vault instanceof CashierVault) {
            throw ValidationException::withMessages([
                'cashier_vault_id' => 'اختر خزينة صراف نشطة.',
            ]);
        }

        return $vault;
    }

    private static function creditBank(AtmBankAccount $account, int $currencyId, string $amount): void
    {
        self::moveBank($account, $currencyId, $amount, true);
    }

    private static function debitBank(
        AtmBankAccount $account,
        int $currencyId,
        string $amount,
        string $errorField = 'amount_usd',
    ): void {
        self::moveBank($account, $currencyId, $amount, false, $errorField);
    }

    private static function moveBank(
        AtmBankAccount $account,
        int $currencyId,
        string $amount,
        bool $add,
        string $errorField = 'amount_usd',
    ): void {
        $balance = AtmBankAccountBalance::query()
            ->where('atm_bank_account_id', $account->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $add && self::exceeds($amount, $available)) {
            $code = Currency::query()->whereKey($currencyId)->value('code') ?? '';
            throw ValidationException::withMessages([
                $errorField => 'رصيد حساب الماكينات من '.$code.' هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }

        if (! $balance instanceof AtmBankAccountBalance) {
            $balance = new AtmBankAccountBalance;
            $balance->atm_bank_account_id = $account->id;
            $balance->currency_id = $currencyId;
            $balance->opening_balance = 0;
            $balance->current_balance = '0.000';
        }

        $balance->current_balance = $add
            ? self::money((float) $available + (float) $amount)
            : self::money((float) $available - (float) $amount);
        $balance->save();
    }

    private static function debitCashierVault(CashierVault $vault, int $currencyId, string $amount): void
    {
        $balance = CashierVaultBalance::query()
            ->where('cashier_vault_id', $vault->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $balance instanceof CashierVaultBalance || self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                'amount_usd' => 'رصيد خزينة الصراف من الدولار هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }

        $balance->current_balance = self::money((float) $available - (float) $amount);
        $balance->save();
    }

    private static function debitAtmExternalAccount(
        AtmExternalAccount $account,
        int $currencyId,
        string $amount,
        bool $allowOverdraft = false,
    ): void {
        $balance = AtmExternalAccountBalance::query()
            ->where('atm_external_account_id', $account->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        $available = self::money($balance?->current_balance ?? 0);

        if (! $balance instanceof AtmExternalAccountBalance) {
            $balance = new AtmExternalAccountBalance;
            $balance->atm_external_account_id = $account->id;
            $balance->currency_id = $currencyId;
            $balance->opening_balance = 0;
            $balance->current_balance = '0.000';
        }

        if (! $allowOverdraft && self::exceeds($amount, $available)) {
            throw ValidationException::withMessages([
                'amount_usd' => 'رصيد حساب الماكينة الخارجي هو '.$available.' ولا يكفي لخصم '.$amount.'.',
            ]);
        }

        $balance->current_balance = self::money((float) $available - (float) $amount);
        $balance->save();
    }

    private static function creditAtmExternalAccount(AtmExternalAccount $account, int $currencyId, string $amount): void
    {
        $balance = AtmExternalAccountBalance::query()
            ->where('atm_external_account_id', $account->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        if (! $balance instanceof AtmExternalAccountBalance) {
            $balance = new AtmExternalAccountBalance;
            $balance->atm_external_account_id = $account->id;
            $balance->currency_id = $currencyId;
            $balance->opening_balance = 0;
            $balance->current_balance = '0.000';
        }

        $balance->current_balance = self::money((float) $balance->current_balance + (float) $amount);
        $balance->save();
    }

    private static function recordOfficeLiability(ExternalOffice $office, int $currencyId, string $amount): void
    {
        $balance = self::officeBalanceRow($office, $currencyId);

        // نفس عرف الحوالات الواردة: الرصيد الموجب يعني مستحق للمكتب.
        $balance->balance = self::money((float) $balance->balance + (float) $amount);
        $balance->save();
    }

    private static function payOfficeBalance(ExternalOffice $office, int $currencyId, string $amount): void
    {
        $balance = self::officeBalanceRow($office, $currencyId);

        // التحويل للمكتب يسدّد مستحقه علينا (أو يُظهر سالباً إن احتفظ بمبلغ لصالحنا).
        $balance->balance = self::money((float) $balance->balance - (float) $amount);
        $balance->save();
    }

    private static function officeBalanceRow(ExternalOffice $office, int $currencyId): ExternalOfficeBalance
    {
        $balance = ExternalOfficeBalance::query()
            ->where('external_office_id', $office->id)
            ->where('currency_id', $currencyId)
            ->lockForUpdate()
            ->first();

        if (! $balance instanceof ExternalOfficeBalance) {
            $balance = new ExternalOfficeBalance;
            $balance->external_office_id = $office->id;
            $balance->currency_id = $currencyId;
            $balance->opening_balance = 0;
            $balance->balance = '0.000';
        }

        return $balance;
    }

    private static function nextDayNumber(WorkDay $workDay): int
    {
        return (int) AtmWithdrawal::query()
            ->where('work_day_id', $workDay->id)
            ->max('day_number') + 1;
    }

    private static function recordMovement(
        WorkDay $workDay,
        ?User $user,
        AtmWithdrawal|AtmBankFee $subject,
        DailyMovementKind $kind,
        string $title,
        string $amount,
        ?int $branchId,
    ): void {
        if (! $user instanceof User) {
            return;
        }

        if ($user->role === UserRole::Cashier) {
            $vault = CashierVault::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (! $vault instanceof CashierVault) {
                throw ValidationException::withMessages([
                    'atm_machine_id' => 'لا توجد خزينة صراف نشطة مرتبطة بالمستخدم.',
                ]);
            }

            DailyMovementService::recordCashier($workDay, $user, $vault, $subject, $kind, $title, $amount);

            return;
        }

        DailyMovementService::recordManager($workDay, $user, $subject, $kind, $title, $amount, $branchId);
    }

    private static function recordCashierOrManager(
        WorkDay $workDay,
        ?User $user,
        CashierVault $vault,
        AtmCashDelivery|AtmOfficeSettlement $subject,
        DailyMovementKind $kind,
        string $title,
        string $amount,
    ): void {
        if (! $user instanceof User) {
            return;
        }

        if ($user->role === UserRole::Cashier) {
            DailyMovementService::recordCashier($workDay, $user, $vault, $subject, $kind, $title, $amount);

            return;
        }

        DailyMovementService::recordManager(
            $workDay,
            $user,
            $subject,
            $kind,
            $title,
            $amount,
            $vault->branch_id ? (int) $vault->branch_id : null,
        );
    }

    private static function recordFundingMovement(
        WorkDay $workDay,
        ?User $user,
        AtmExternalFunding $funding,
        string $title,
        string $amount,
        ?int $branchId,
        mixed $vaultId = null,
    ): void {
        if (! $user instanceof User) {
            return;
        }

        if ($user->role === UserRole::Cashier) {
            $vault = self::resolveCashierVault($vaultId, $user);
            DailyMovementService::recordCashier(
                $workDay,
                $user,
                $vault,
                $funding,
                DailyMovementKind::AtmExternalFunding,
                $title,
                $amount,
            );

            return;
        }

        DailyMovementService::recordManager(
            $workDay,
            $user,
            $funding,
            DailyMovementKind::AtmExternalFunding,
            $title,
            $amount,
            $branchId,
        );
    }

    private static function money(mixed $value): string
    {
        return number_format((float) str_replace([',', ' '], '', trim((string) $value)), 3, '.', '');
    }

    private static function rate(mixed $value): string
    {
        return number_format((float) str_replace([',', ' '], '', trim((string) $value)), 6, '.', '');
    }

    private static function percent(mixed $value): string
    {
        return number_format((float) str_replace([',', ' '], '', trim((string) $value)), 3, '.', '');
    }

    private static function exceeds(string $amount, string $available): bool
    {
        return round((float) $amount, 3) > round((float) $available, 3);
    }
}
