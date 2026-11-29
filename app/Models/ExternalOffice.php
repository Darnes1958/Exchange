<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExternalOffice extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'country_id',
        'is_active',
        'notes',
    ];

    protected static function booted(): void
    {
        static::deleting(function (ExternalOffice $office): void {
            if ($office->transfers()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء مكتب له حوالات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(ExternalOfficeBalance::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(ExternalTransfer::class);
    }

    public function currencyBalance(int $currencyId): string
    {
        return number_format((float) ($this->balances()
            ->where('currency_id', $currencyId)
            ->value('balance') ?? 0), 3, '.', '');
    }

    public function balancesSummary(): string
    {
        $this->loadMissing('balances.currency');

        if ($this->balances->isEmpty()) {
            return '—';
        }

        return $this->balances
            ->map(function (ExternalOfficeBalance $balance): string {
                $code = $balance->currency?->code ?? '';

                return trim($code.' '.number_format((float) $balance->balance, 3, '.', ','));
            })
            ->implode(' | ');
    }
}
