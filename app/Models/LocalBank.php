<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Validation\ValidationException;

class LocalBank extends CompanyModel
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
        static::saving(function (LocalBank $bank): void {
            $bank->name = trim((string) $bank->name);

            $taken = static::query()
                ->where('name', $bank->name)
                ->when($bank->exists, fn ($query) => $query->whereKeyNot($bank->getKey()))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'name' => 'هذا المصرف موجود.',
                ]);
            }
        });

        static::deleting(function (LocalBank $bank): void {
            if ($bank->accounts()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء مصرف له حسابات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(LocalBankBranch::class);
    }

    public function accounts(): HasManyThrough
    {
        return $this->hasManyThrough(BankAccount::class, LocalBankBranch::class);
    }
}
