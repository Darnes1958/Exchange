<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransferOffice extends CompanyModel
{
    protected $fillable = [
        'name',
        'city',
        'balance',
    ];

    protected static function booted(): void
    {
        static::deleting(function (TransferOffice $office): void {
            if ($office->transfers()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء مكتب له حوالات.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:3',
        ];
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(InternalTransfer::class);
    }
}
