<?php

namespace App\Models;

use App\Support\OpeningPhase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransferOffice extends CompanyModel
{
    protected $fillable = [
        'name',
        'city_id',
        'opening_balance',
        'cost_price',
    ];

    protected static function booted(): void
    {
        static::creating(function (TransferOffice $office): void {
            if (! OpeningPhase::canEditOpeningBalances()) {
                $office->opening_balance = 0;
                $office->cost_price = null;
            }

            if ($office->opening_balance === null) {
                $office->opening_balance = 0;
            }

            if (! $office->isDirty('balance')) {
                $office->balance = $office->opening_balance;
            }
        });

        static::updating(function (TransferOffice $office): void {
            if ($office->isDirty('opening_balance') && ! OpeningPhase::canEditOpeningBalances()) {
                $office->opening_balance = $office->getOriginal('opening_balance');
            }

            $openingChanged = static::openingBalanceChanged($office);

            if ($office->isDirty('cost_price')) {
                static::guardCostPrice($office, $openingChanged);
            }

            if (! $openingChanged) {
                return;
            }

            $movements = (float) $office->getOriginal('balance') - (float) $office->getOriginal('opening_balance');
            $office->balance = number_format((float) $office->opening_balance + $movements, 3, '.', '');
        });

        static::deleting(function (TransferOffice $office): void {
            if ($office->transfers()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء مكتب له حوالات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:3',
            'balance' => 'decimal:3',
            'cost_price' => 'decimal:6',
        ];
    }

    protected static function openingBalanceChanged(TransferOffice $office): bool
    {
        if (! $office->isDirty('opening_balance')) {
            return false;
        }

        return round((float) $office->opening_balance, 3) !== round((float) $office->getOriginal('opening_balance'), 3);
    }

    protected static function guardCostPrice(TransferOffice $office, bool $openingChanged): void
    {
        if ($openingChanged && OpeningPhase::canEditOpeningBalances()) {
            if (blank($office->cost_price) && filled($office->getOriginal('cost_price'))) {
                $office->cost_price = $office->getOriginal('cost_price');
            }

            return;
        }

        $office->cost_price = $office->getOriginal('cost_price');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(InternalTransfer::class);
    }
}
