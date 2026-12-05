<?php

namespace App\Models;

use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Models\Concerns\HasDailyMovements;
use App\Services\CustomerBalanceLedger;
use App\Services\DailyMovementService;
use App\Services\VoucherCash;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class Voucher extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'type',
        'customer_id',
        'currency_id',
        'amount',
        'rate',
        'lyd_amount',
        'voucher_date',
        'exchange_deal_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => VoucherType::class,
            'amount' => 'decimal:3',
            'rate' => 'decimal:6',
            'lyd_amount' => 'decimal:3',
            'voucher_date' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function exchangeDeal(): BelongsTo
    {
        return $this->belongsTo(ExchangeDeal::class);
    }

    public function isCancelled(): bool
    {
        if ($this->relationLoaded('dailyMovements')) {
            return $this->dailyMovements->contains(
                fn (DailyMovement $movement): bool => $movement->kind === DailyMovementKind::VoucherCancel,
            );
        }

        return $this->dailyMovements()->where('kind', DailyMovementKind::VoucherCancel)->exists();
    }

    public function cancel(User $user): void
    {
        OpeningPhase::assertOperationsAllowed();
        WorkDayGate::assertToday();

        if ($user->role !== UserRole::Cashier) {
            throw ValidationException::withMessages([
                'amount' => 'إلغاء الإيصال للصراف فقط.',
            ]);
        }

        $this->refresh();

        if (filled($this->exchange_deal_id)) {
            throw ValidationException::withMessages([
                'amount' => 'يُلغى هذا الإيصال مع عملية البيع أو الشراء.',
            ]);
        }

        if ($this->isCancelled()) {
            throw ValidationException::withMessages([
                'amount' => 'الإيصال ملغى.',
            ]);
        }

        $day = WorkDay::current();
        $movement = $this->dailyMovement()->first();
        $vault = $movement instanceof DailyMovement
            ? CashierVault::query()->whereKey($movement->cashier_vault_id)->where('is_active', true)->first()
            : null;

        if (! $day instanceof WorkDay || ! $movement instanceof DailyMovement || ! $vault instanceof CashierVault
            || (int) $movement->work_day_id !== (int) $day->id || (int) $movement->user_id !== (int) $user->id) {
            throw ValidationException::withMessages([
                'amount' => 'الإلغاء لصراف الإيصال وفي يوم عمله المفتوح فقط.',
            ]);
        }

        DB::connection($this->getConnectionName())->transaction(function () use ($user, $day, $vault): void {
            VoucherCash::assertReversal($this);
            $this->postBalance(reverse: true);
            VoucherCash::apply($this, reverse: true);
            DailyMovementService::recordCashier(
                $day,
                $user,
                $vault,
                $this,
                DailyMovementKind::VoucherCancel,
                'إلغاء '.($this->type === VoucherType::Payment ? 'إيصال دفع' : 'إيصال قبض'),
                $this->lyd_amount,
            );
        });
    }

    protected static function booted(): void
    {
        static::saving(function (Voucher $voucher): void {
            OpeningPhase::assertOperationsAllowed();
            WorkDayGate::assertToday();
            $voucher->applyLydCounterpart();
            VoucherCash::prepare($voucher);
        });

        static::created(function (Voucher $voucher): void {
            $voucher->postBalance();
            VoucherCash::apply($voucher);
            $voucher->syncJournal();
        });

        static::updating(function (Voucher $voucher): void {
            $user = Auth::user();

            if ($user instanceof User && $user->role === UserRole::Cashier) {
                throw ValidationException::withMessages([
                    'amount' => 'لا يمكن تعديل الإيصال. يمكن إلغاؤه فقط.',
                ]);
            }
        });

        static::updated(function (Voucher $voucher): void {
            if ($voucher->wasChanged(['customer_id', 'type', 'lyd_amount'])) {
                CustomerBalanceLedger::applyVoucher(
                    (int) $voucher->getOriginal('customer_id'),
                    (string) $voucher->getOriginal('lyd_amount'),
                    $voucher->getOriginal('type'),
                    reverse: true,
                );
                $voucher->postBalance();
            }

            VoucherCash::sync($voucher);

            $voucher->syncJournal();
        });

        static::deleting(function (Voucher $voucher): void {
            OpeningPhase::assertOperationsAllowed();
            WorkDayGate::assertToday();

            $user = Auth::user();

            if ($user instanceof User && $user->role === UserRole::Cashier && blank($voucher->exchange_deal_id)) {
                throw ValidationException::withMessages([
                    'amount' => 'لا يمكن حذف الإيصال. يمكن إلغاؤه فقط.',
                ]);
            }

            VoucherCash::assertReversal($voucher);
        });

        static::deleted(function (Voucher $voucher): void {
            $voucher->postBalance(reverse: true);
            VoucherCash::apply($voucher, reverse: true);
            $voucher->removeJournal();
        });
    }

    private function applyLydCounterpart(): void
    {
        $amount = number_format((float) $this->amount, 3, '.', '');

        if (blank($this->exchange_deal_id)) {
            $this->forceLibyanDinar($amount);

            return;
        }

        $currency = Currency::query()->find($this->currency_id);

        if (! $currency instanceof Currency) {
            throw ValidationException::withMessages([
                'currency_id' => 'حدد العملة.',
            ]);
        }

        if ($currency->isLibyanDinar()) {
            $this->rate = '1.000000';
            $this->lyd_amount = $amount;

            return;
        }

        $rate = number_format((float) $this->rate, 6, '.', '');

        if ((float) $rate <= 0) {
            throw ValidationException::withMessages([
                'rate' => 'أدخل سعراً أكبر من صفر.',
            ]);
        }

        $this->rate = $rate;
        $this->lyd_amount = number_format((float) $amount * (float) $rate, 3, '.', '');
    }

    private function forceLibyanDinar(string $amount): void
    {
        $lyd = Currency::query()->where('code', 'LYD')->first();

        if (! $lyd instanceof Currency) {
            throw ValidationException::withMessages([
                'amount' => 'لا توجد عملة الدينار الليبي.',
            ]);
        }

        $this->currency_id = $lyd->id;
        $this->rate = '1.000000';
        $this->lyd_amount = $amount;
    }

    private function postBalance(bool $reverse = false): void
    {
        CustomerBalanceLedger::applyVoucher(
            (int) $this->customer_id,
            (string) $this->lyd_amount,
            $this->type,
            $reverse,
        );
    }

    private function syncJournal(): void
    {
        if (! $this->journalTableExists()) {
            return;
        }

        $movement = $this->dailyMovement()->first();

        if ($movement instanceof DailyMovement) {
            $movement->kind = $this->journalKind();
            $movement->title = $this->journalTitle();
            $movement->amount = number_format((float) $this->lyd_amount, 3, '.', '');
            $movement->save();

            return;
        }

        $user = Auth::user();
        $day = WorkDay::current();

        if (! $user instanceof User || ! $day instanceof WorkDay) {
            return;
        }

        if ($user->role === UserRole::Cashier) {
            $vaultId = $this->getAttribute('cashier_vault_id');
            $vault = filled($vaultId)
                ? CashierVault::query()->whereKey($vaultId)->where('is_active', true)->first()
                : CashierVault::query()->where('user_id', $user->id)->where('is_active', true)->first();

            if (! $vault instanceof CashierVault) {
                return;
            }

            DailyMovementService::recordCashier(
                $day,
                $user,
                $vault,
                $this,
                $this->journalKind(),
                $this->journalTitle(),
                $this->lyd_amount,
            );

            return;
        }

        $branchId = $user->branch_id ? (int) $user->branch_id : null;
        $mainVaultId = $this->getAttribute('main_vault_id');

        if (filled($mainVaultId)) {
            $mainBranchId = MainVault::query()->whereKey($mainVaultId)->value('branch_id');
            $branchId = $mainBranchId ? (int) $mainBranchId : $branchId;
        }

        if ($branchId === null && CompanySetting::hidesBranchChoice()) {
            $branchId = Branch::query()->orderBy('id')->value('id');
            $branchId = $branchId ? (int) $branchId : null;
        }

        DailyMovementService::recordManager(
            $day,
            $user,
            $this,
            $this->journalKind(),
            $this->journalTitle(),
            $this->lyd_amount,
            $branchId,
        );
    }

    private function removeJournal(): void
    {
        if (! $this->journalTableExists()) {
            return;
        }

        $this->dailyMovements()->delete();
    }

    private function journalKind(): DailyMovementKind
    {
        return $this->type === VoucherType::Payment
            ? DailyMovementKind::VoucherPayment
            : DailyMovementKind::VoucherReceipt;
    }

    private function journalTitle(): string
    {
        $this->loadMissing(['customer', 'currency']);
        $label = $this->journalKind()->label();

        if ($this->exchange_deal_id) {
            $label .= ' عن عملية '.($this->type === VoucherType::Payment ? 'الشراء' : 'البيع').' رقم '.$this->exchange_deal_id;
        }

        $detail = trim(implode(' ', array_filter([
            $this->customer?->name,
            $this->currency?->code,
            number_format((float) $this->amount, 3, '.', ''),
        ])));

        return $detail !== '' ? $label.' — '.$detail : $label;
    }

    private function journalTableExists(): bool
    {
        $connection = $this->getConnectionName();

        if (is_string($connection) && $connection !== '') {
            return Schema::connection($connection)->hasTable('daily_movements');
        }

        return Schema::hasTable('daily_movements');
    }
}
