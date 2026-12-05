<?php

namespace App\Models;

use App\Enums\BankTransferMethod;
use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankTransfer extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'from_bank_account_id',
        'to_bank_account_id',
        'currency_id',
        'transfer_date',
        'amount',
        'method',
        'check_number',
        'notes',
        'user_id',
        'user_name',
    ];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'amount' => 'decimal:3',
            'method' => BankTransferMethod::class,
        ];
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'from_bank_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'to_bank_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
