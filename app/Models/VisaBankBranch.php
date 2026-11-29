<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class VisaBankBranch extends CompanyModel
{
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'visa_bank_id',
        'name',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::saving(function (VisaBankBranch $branch): void {
            $branch->name = trim((string) $branch->name);

            $taken = static::query()
                ->where('visa_bank_id', $branch->visa_bank_id)
                ->where('name', $branch->name)
                ->when($branch->exists, fn ($query) => $query->whereKeyNot($branch->getKey()))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'name' => 'هذا الفرع موجود في المصرف.',
                ]);
            }
        });

        static::deleting(function (VisaBankBranch $branch): void {
            if ($branch->cards()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء فرع له بطاقات.');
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
        return $this->belongsTo(VisaBank::class, 'visa_bank_id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(VisaCard::class);
    }
}
