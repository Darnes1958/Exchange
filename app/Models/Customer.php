<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends CompanyModel
{
    protected $fillable = [
        'name',
        'phone',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            if ($customer->is_general) {
                $customer->name = 'عام';
                $customer->phone = null;
            }
        });

        static::deleting(function (Customer $customer): void {
            if ($customer->is_general || (int) $customer->id === 1) {
                throw new AuthorizationException('لا يمكن إلغاء الزبون العام.');
            }

            if ($customer->hasTransactions()) {
                throw new AuthorizationException('لا يمكن إلغاء زبون له معاملات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_general' => 'boolean',
        ];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(CustomerBalance::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(Voucher::class);
    }

    public function exchangeDeals(): HasMany
    {
        return $this->hasMany(ExchangeDeal::class);
    }

    public function hasTransactions(): bool
    {
        return $this->exchangeDeals()->exists() || $this->vouchers()->exists();
    }
}
