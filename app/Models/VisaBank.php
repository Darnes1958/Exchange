<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaBank extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'is_active',
        'notes',
    ];

    protected static function booted(): void
    {
        static::deleting(function (VisaBank $bank): void {
            if ($bank->cards()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء مصرف له بطاقات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function cards(): HasMany
    {
        return $this->hasMany(VisaCard::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(VisaBankBranch::class);
    }
}
