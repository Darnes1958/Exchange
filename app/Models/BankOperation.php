<?php

namespace App\Models;

use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankOperation extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'bank_account_id',
        'currency_id',
        'bank_operation_type_id',
        'operation_date',
        'amount',
        'user_id',
        'user_name',
    ];

    protected function casts(): array
    {
        return [
            'operation_date' => 'date',
            'amount' => 'decimal:3',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(BankOperationType::class, 'bank_operation_type_id');
    }
}
