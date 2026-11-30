<?php

namespace App\Models;

use App\Enums\IncomingCommission;
use App\Enums\InternalTransferDirection;
use App\Enums\InternalTransferSettlement;
use App\Enums\InternalTransferStatus;
use App\Enums\OutgoingCommission;
use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalTransfer extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'work_day_id',
        'external_office_id',
        'cashier_vault_id',
        'currency_id',
        'direction',
        'status',
        'reference',
        'sender_name',
        'sender_phone',
        'sender_identity',
        'amount',
        'rate',
        'lyd_amount',
        'commission',
        'commission_type',
        'cash_amount',
        'office_amount',
        'profit',
        'settlement',
        'bank_account_id',
        'recipient_name',
        'recipient_identity',
        'recipient_phone',
        'user_id',
        'user_name',
    ];

    protected function casts(): array
    {
        return [
            'direction' => InternalTransferDirection::class,
            'status' => InternalTransferStatus::class,
            'settlement' => InternalTransferSettlement::class,
            'amount' => 'decimal:3',
            'rate' => 'decimal:6',
            'lyd_amount' => 'decimal:3',
            'commission' => 'decimal:3',
            'cash_amount' => 'decimal:3',
            'office_amount' => 'decimal:3',
            'profit' => 'decimal:3',
        ];
    }

    public function commissionLabel(): string
    {
        $type = (string) $this->commission_type;

        if ($this->direction === InternalTransferDirection::Incoming) {
            return IncomingCommission::tryFrom($type)?->label() ?? $type;
        }

        return OutgoingCommission::tryFrom($type)?->label() ?? $type;
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ExternalOffice::class, 'external_office_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function cashierVault(): BelongsTo
    {
        return $this->belongsTo(CashierVault::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }
}
