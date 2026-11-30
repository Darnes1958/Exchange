<?php

namespace App\Models;

use App\Support\OpeningPhase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ExternalOfficeBalance extends CompanyModel
{
    protected $fillable = [
        'external_office_id',
        'currency_id',
        'opening_balance',
        'cost_price',
    ];

    protected static function booted(): void
    {
        static::saving(function (ExternalOfficeBalance $balance): void {
            static::assertForeignCurrency($balance);

            $duplicate = static::query()
                ->where('external_office_id', $balance->external_office_id)
                ->where('currency_id', $balance->currency_id)
                ->when($balance->exists, fn ($query) => $query->whereKeyNot($balance->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'currency_id' => 'هذه العملة مسجّلة للمكتب.',
                ]);
            }
        });

        static::creating(function (ExternalOfficeBalance $balance): void {
            if (! OpeningPhase::canEditOpeningBalances()) {
                $balance->opening_balance = 0;
                $balance->cost_price = null;
            }

            if ($balance->opening_balance === null) {
                $balance->opening_balance = 0;
            }

            if (! $balance->isDirty('balance')) {
                $balance->balance = $balance->opening_balance;
            }
        });

        static::updating(function (ExternalOfficeBalance $balance): void {
            if ($balance->isDirty('opening_balance') && ! OpeningPhase::canEditOpeningBalances()) {
                $balance->opening_balance = $balance->getOriginal('opening_balance');
            }

            $openingChanged = static::openingBalanceChanged($balance);

            if ($balance->isDirty('cost_price')) {
                static::guardCostPrice($balance, $openingChanged);
            }

            if (! $openingChanged) {
                return;
            }

            $movements = (float) $balance->getOriginal('balance') - (float) $balance->getOriginal('opening_balance');
            $balance->balance = number_format((float) $balance->opening_balance + $movements, 3, '.', '');
        });
    }

    protected static function assertForeignCurrency(ExternalOfficeBalance $balance): void
    {
        $currency = $balance->currency;

        if (! $currency instanceof Currency && filled($balance->currency_id)) {
            $currency = Currency::query()->find($balance->currency_id);
        }

        if (! $currency instanceof Currency || ! $currency->isLibyanDinar()) {
            return;
        }

        throw ValidationException::withMessages([
            'currency_id' => 'المكتب الخارجي يقبل العملات الأجنبية فقط.',
        ]);
    }

    protected static function openingBalanceChanged(ExternalOfficeBalance $balance): bool
    {
        if (! $balance->isDirty('opening_balance')) {
            return false;
        }

        return round((float) $balance->opening_balance, 3) !== round((float) $balance->getOriginal('opening_balance'), 3);
    }

    protected static function guardCostPrice(ExternalOfficeBalance $balance, bool $openingChanged): void
    {
        if ($openingChanged && OpeningPhase::canEditOpeningBalances()) {
            if (blank($balance->cost_price) && filled($balance->getOriginal('cost_price'))) {
                $balance->cost_price = $balance->getOriginal('cost_price');
            }

            return;
        }

        $balance->cost_price = $balance->getOriginal('cost_price');
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:3',
            'balance' => 'decimal:3',
            'cost_price' => 'decimal:6',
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
