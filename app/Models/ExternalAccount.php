<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalAccount extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
        'sort_order' => 100,
    ];

    protected $fillable = [
        'name',
        'country_id',
        'sort_order',
        'is_active',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (ExternalAccount $account): void {
            $account->name = trim((string) $account->name);
        });

        static::deleting(function (ExternalAccount $account): void {
            if ($account->movements()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء حساب خارجي له حركات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(ExternalAccountBalance::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ExternalBankMovement::class);
    }

    public function label(): string
    {
        $flag = $this->country?->flag() ?? '';

        return trim($flag.' '.$this->name);
    }

    public function allowsCurrency(Currency $currency): bool
    {
        return strtoupper($currency->code) !== 'LYD';
    }
}
