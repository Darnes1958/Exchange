<?php

namespace App\Models;

use App\Support\OpeningPhase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class AtmBankAccountBalance extends CompanyModel
{
    protected $fillable = [
        'atm_bank_account_id',
        'currency_id',
        'opening_balance',
        'cost_price',
    ];

    public bool $recalculatingCostPrice = false;

    protected static function booted(): void
    {
        static::creating(function (AtmBankAccountBalance $balance): void {
            static::assertCurrency($balance);

            if (! OpeningPhase::canEditOpeningBalances()) {
                $balance->opening_balance = 0;
                $balance->cost_price = null;
            }

            if ($balance->currency?->isLibyanDinar() || static::currencyIsLyd($balance)) {
                $balance->cost_price = 1;
            }

            $balance->current_balance = $balance->opening_balance ?? 0;
        });

        static::updating(function (AtmBankAccountBalance $balance): void {
            if ($balance->isDirty('currency_id')) {
                static::assertCurrency($balance);
            }

            if ($balance->isDirty('opening_balance') && ! OpeningPhase::canEditOpeningBalances()) {
                $balance->opening_balance = $balance->getOriginal('opening_balance');
            }

            $openingChanged = static::openingBalanceChanged($balance);

            if ($balance->isDirty('cost_price')) {
                static::guardCostPrice($balance, $openingChanged);
            }

            if ($balance->currency?->isLibyanDinar() || static::currencyIsLyd($balance)) {
                $balance->cost_price = 1;
            }

            if (! $openingChanged) {
                return;
            }

            $movements = (float) $balance->getOriginal('current_balance') - (float) $balance->getOriginal('opening_balance');
            $balance->current_balance = number_format((float) $balance->opening_balance + $movements, 3, '.', '');
        });
    }

    protected static function guardCostPrice(AtmBankAccountBalance $balance, bool $openingChanged): void
    {
        if ($balance->recalculatingCostPrice) {
            $balance->recalculatingCostPrice = false;

            return;
        }

        if ($openingChanged && OpeningPhase::canEditOpeningBalances()) {
            if (blank($balance->cost_price) && filled($balance->getOriginal('cost_price'))) {
                $balance->cost_price = $balance->getOriginal('cost_price');
            }

            return;
        }

        $balance->cost_price = $balance->getOriginal('cost_price');
    }

    protected static function openingBalanceChanged(AtmBankAccountBalance $balance): bool
    {
        if (! $balance->isDirty('opening_balance')) {
            return false;
        }

        return round((float) $balance->opening_balance, 3) !== round((float) $balance->getOriginal('opening_balance'), 3);
    }

    protected static function assertCurrency(AtmBankAccountBalance $balance): void
    {
        $account = $balance->account;

        if (! $account instanceof AtmBankAccount && filled($balance->atm_bank_account_id)) {
            $account = AtmBankAccount::query()->find($balance->atm_bank_account_id);
        }

        $currency = $balance->currency;

        if (! $currency instanceof Currency && filled($balance->currency_id)) {
            $currency = Currency::query()->find($balance->currency_id);
        }

        if (! $account instanceof AtmBankAccount || ! $currency instanceof Currency || $account->allowsCurrency($currency)) {
            return;
        }

        throw ValidationException::withMessages([
            'currency_id' => 'حساب الماكينات يقبل الدينار والدولار واليورو فقط.',
        ]);
    }

    protected static function currencyIsLyd(AtmBankAccountBalance $balance): bool
    {
        $currency = $balance->currency;

        if (! $currency instanceof Currency && filled($balance->currency_id)) {
            $currency = Currency::query()->find($balance->currency_id);
        }

        return $currency instanceof Currency && $currency->isLibyanDinar();
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:3',
            'current_balance' => 'decimal:3',
            'cost_price' => 'decimal:6',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AtmBankAccount::class, 'atm_bank_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
