<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ExternalAccountBalance extends CompanyModel
{
    protected $fillable = [
        'external_account_id',
        'currency_id',
        'opening_balance',
    ];

    protected static function booted(): void
    {
        static::creating(function (ExternalAccountBalance $balance): void {
            static::assertCurrency($balance);

            if (! static::actorCanAdjustCarriedBalance()) {
                $balance->opening_balance = 0;
            }

            $balance->current_balance = $balance->opening_balance ?? 0;
        });

        static::updating(function (ExternalAccountBalance $balance): void {
            if ($balance->isDirty('currency_id')) {
                static::assertCurrency($balance);
            }

            if (! $balance->isDirty('opening_balance')) {
                return;
            }

            if (! static::actorCanAdjustCarriedBalance()) {
                $balance->opening_balance = $balance->getOriginal('opening_balance');

                return;
            }

            $movements = (float) $balance->getOriginal('current_balance') - (float) $balance->getOriginal('opening_balance');
            $balance->current_balance = number_format((float) $balance->opening_balance + $movements, 3, '.', '');
        });
    }

    protected static function assertCurrency(ExternalAccountBalance $balance): void
    {
        $account = $balance->account;

        if (! $account instanceof ExternalAccount && filled($balance->external_account_id)) {
            $account = ExternalAccount::query()->find($balance->external_account_id);
        }

        $currency = $balance->currency;

        if (! $currency instanceof Currency && filled($balance->currency_id)) {
            $currency = Currency::query()->find($balance->currency_id);
        }

        if (! $account instanceof ExternalAccount || ! $currency instanceof Currency || $account->allowsCurrency($currency)) {
            return;
        }

        throw ValidationException::withMessages([
            'currency_id' => 'الحساب الخارجي يقبل العملات الأجنبية فقط.',
        ]);
    }

    protected static function actorCanAdjustCarriedBalance(): bool
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return true;
        }

        return $user->canAdjustCarriedBalance();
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
        return $this->belongsTo(ExternalAccount::class, 'external_account_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
