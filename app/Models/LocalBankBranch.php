<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class LocalBankBranch extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'local_bank_id',
        'name',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::saving(function (LocalBankBranch $branch): void {
            $branch->name = trim((string) $branch->name);

            $taken = static::query()
                ->where('local_bank_id', $branch->local_bank_id)
                ->where('name', $branch->name)
                ->when($branch->exists, fn ($query) => $query->whereKeyNot($branch->getKey()))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'name' => 'هذا الفرع موجود في المصرف.',
                ]);
            }
        });

        static::deleting(function (LocalBankBranch $branch): void {
            if ($branch->accounts()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء فرع له حسابات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(LocalBank::class, 'local_bank_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }
}
