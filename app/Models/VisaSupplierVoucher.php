<?php

namespace App\Models;

use App\Enums\DailyMovementKind;
use App\Enums\VisaCardSettlement;
use App\Enums\VoucherType;
use App\Models\Concerns\HasDailyMovements;
use App\Services\VisaSupplierVoucherService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaSupplierVoucher extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'type',
        'visa_supplier_id',
        'amount',
        'voucher_date',
        'settlement',
        'bank_account_id',
        'visa_card_id',
        'work_day_id',
        'cashier_vault_id',
        'user_id',
        'user_name',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => VoucherType::class,
            'amount' => 'decimal:3',
            'voucher_date' => 'date',
            'settlement' => VisaCardSettlement::class,
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(VisaSupplier::class, 'visa_supplier_id');
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(VisaCard::class, 'visa_card_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function cashierVault(): BelongsTo
    {
        return $this->belongsTo(CashierVault::class);
    }

    public function isLinkedToCard(): bool
    {
        return filled($this->visa_card_id);
    }

    public function isCancelled(): bool
    {
        if ($this->relationLoaded('dailyMovements')) {
            return $this->dailyMovements->contains(
                fn (DailyMovement $movement): bool => $movement->kind === DailyMovementKind::VisaSupplierVoucherCancel,
            );
        }

        return $this->dailyMovements()->where('kind', DailyMovementKind::VisaSupplierVoucherCancel)->exists();
    }

    public function cancel(User $user): void
    {
        VisaSupplierVoucherService::cancel($this, $user);
    }

    public function label(): string
    {
        $type = $this->type instanceof VoucherType ? $this->type->label() : 'إيصال';

        return 'إيصال '.$type.' زبون فيزا';
    }
}
