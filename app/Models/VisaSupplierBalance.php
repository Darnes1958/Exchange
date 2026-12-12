<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaSupplierBalance extends CompanyModel
{
    protected $fillable = [
        'visa_supplier_id',
        'currency_id',
        'opening_balance',
        'current_balance',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:3',
            'current_balance' => 'decimal:3',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(VisaSupplier::class, 'visa_supplier_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
