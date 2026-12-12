<?php

namespace App\Models;

use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AtmExternalFunding extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'work_day_id',
        'atm_machine_id',
        'atm_bank_account_id',
        'atm_external_account_id',
        'currency_id',
        'amount',
        'user_id',
        'user_name',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
        ];
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(AtmMachine::class, 'atm_machine_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(AtmBankAccount::class, 'atm_bank_account_id');
    }

    public function externalAccount(): BelongsTo
    {
        return $this->belongsTo(AtmExternalAccount::class, 'atm_external_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
