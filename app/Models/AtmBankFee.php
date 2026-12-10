<?php

namespace App\Models;

use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AtmBankFee extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'atm_withdrawal_id',
        'work_day_id',
        'atm_bank_account_id',
        'fee_date',
        'amount_usd',
        'narrative',
        'user_id',
        'user_name',
    ];

    protected function casts(): array
    {
        return [
            'fee_date' => 'date',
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

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(AtmBankAccount::class, 'atm_bank_account_id');
    }
}
