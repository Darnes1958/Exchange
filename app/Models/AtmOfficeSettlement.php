<?php

namespace App\Models;

use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AtmOfficeSettlement extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'atm_withdrawal_id',
        'work_day_id',
        'external_office_id',
        'atm_external_account_id',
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

    public function externalOffice(): BelongsTo
    {
        return $this->belongsTo(ExternalOffice::class);
    }

    public function externalAccount(): BelongsTo
    {
        return $this->belongsTo(AtmExternalAccount::class, 'atm_external_account_id');
    }
}
