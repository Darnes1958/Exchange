<?php

namespace App\Models;

use App\Support\OpeningPhase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class AtmExternalAccountBalance extends CompanyModel
{
    protected $fillable = [
        'atm_external_account_id',
        'currency_id',
        'opening_balance',
    ];

    protected static function booted(): void
    {
        static::creating(function (AtmExternalAccountBalance $balance): void {
            static::assertCurrency($balance);

            if (! OpeningPhase::canEditOpeningBalances()) {
                $balance->opening_balance = 0;
            }

            $balance->current_balance = $balance->opening_balance ?? 0;
        });

        static::updating(function (AtmExternalAccountBalance $balance): void {
            if ($balance->isDirty('currency_id')) {
                static::assertCurrency($balance);
            }

            if ($balance->isDirty('opening_balance') && ! OpeningPhase::canEditOpeningBalances()) {
                $balance->opening_balance = $balance->getOriginal('opening_balance');
            }

            if (! $balance->isDirty('opening_balance')) {
                return;
            }

            $movements = (float) $balance->getOriginal('current_balance') - (float) $balance->getOriginal('opening_balance');
            $balance->current_balance = number_format((float) $balance->opening_balance + $movements, 3, '.', '');
        });
    }

    protected static function assertCurrency(AtmExternalAccountBalance $balance): void
    {
        $currency = $balance->currency;

        if (! $currency instanceof Currency && filled($balance->currency_id)) {
            $currency = Currency::query()->find($balance->currency_id);
        }

        if (! $currency instanceof Currency) {
            return;
        }

        if (! in_array(strtoupper($currency->code), AtmExternalAccount::CURRENCY_CODES, true)) {
            throw ValidationException::withMessages([
                'currency_id' => 'حساب الماكينة الخارجي بالدولار أو اليورو فقط.',
            ]);
        }
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:3',
            'current_balance' => 'decimal:3',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AtmExternalAccount::class, 'atm_external_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
