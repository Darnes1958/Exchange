<?php

namespace App\Models;

use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AtmCashDelivery extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'atm_withdrawal_id',
        'work_day_id',
        'cashier_vault_id',
        'amount_usd',
        'user_id',
        'user_name',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount_usd' => 'decimal:3',
        ];
    }

    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(AtmWithdrawal::class, 'atm_withdrawal_id');
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function cashierVault(): BelongsTo
    {
        return $this->belongsTo(CashierVault::class);
    }
}
