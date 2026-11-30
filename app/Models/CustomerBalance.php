<?php

namespace App\Models;

use App\Support\OpeningPhase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CustomerBalance extends CompanyModel
{
    protected $fillable = [
        'customer_id',
        'currency_id',
        'opening_balance',
    ];

    protected static function booted(): void
    {
        static::saving(function (CustomerBalance $balance): void {
            $customer = $balance->customer;

            if (! $customer instanceof Customer && filled($balance->customer_id)) {
                $customer = Customer::query()->find($balance->customer_id);
            }

            if ($customer instanceof Customer && $customer->is_general) {
                throw ValidationException::withMessages([
                    'customer_id' => 'الزبون العام لا يُفتح له رصيد.',
                ]);
            }

            $duplicate = static::query()
                ->where('customer_id', $balance->customer_id)
                ->where('currency_id', $balance->currency_id)
                ->when($balance->exists, fn ($query) => $query->whereKeyNot($balance->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'currency_id' => 'هذه العملة مسجّلة للزبون.',
                ]);
            }
        });

        static::creating(function (CustomerBalance $balance): void {
            if (! static::actorCanAdjustCarriedBalance()) {
                $balance->opening_balance = 0;
            }

            $balance->current_balance = $balance->opening_balance ?? 0;
        });

        static::updating(function (CustomerBalance $balance): void {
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

    protected static function actorCanAdjustCarriedBalance(): bool
    {
        return OpeningPhase::canEditOpeningBalances();
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:3',
            'current_balance' => 'decimal:3',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
