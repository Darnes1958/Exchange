<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaSupplier extends CompanyModel
{
    protected $fillable = [
        'name',
        'phone',
        'notes',
    ];

    protected static function booted(): void
    {
        static::saving(function (VisaSupplier $supplier): void {
            if ($supplier->is_general) {
                $supplier->name = 'بسام';
                $supplier->phone = null;
            }
        });

        static::deleting(function (VisaSupplier $supplier): void {
            if ($supplier->is_general) {
                throw new AuthorizationException('لا يمكن إلغاء زبون الفيزا العام.');
            }

            if ($supplier->cards()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء زبون فيزا له بطاقات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_general' => 'boolean',
        ];
    }

    public function cards(): HasMany
    {
        return $this->hasMany(VisaCard::class);
    }

    public function balances(): HasMany
    {
        return $this->hasMany(VisaSupplierBalance::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(VisaSupplierVoucher::class);
    }

    public static function generalId(): ?int
    {
        $id = static::query()->where('is_general', true)->value('id');

        return $id !== null ? (int) $id : null;
    }
}
