<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExternalOfficeBalance extends CompanyModel
{
    protected $fillable = [
        'external_office_id',
        'currency_id',
        'balance',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:3',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ExternalOffice::class, 'external_office_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
