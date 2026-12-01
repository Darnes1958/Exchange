<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class City extends CompanyModel
{
    protected $fillable = [
        'name',
    ];

    protected static function booted(): void
    {
        static::saving(function (City $city): void {
            $city->name = trim((string) $city->name);

            if ($city->name === '') {
                throw ValidationException::withMessages([
                    'name' => 'حدد اسم المدينة.',
                ]);
            }

            $taken = static::query()
                ->where('name', $city->name)
                ->when($city->exists, fn ($query) => $query->whereKeyNot($city->getKey()))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'name' => 'هذه المدينة موجودة.',
                ]);
            }
        });

        static::deleting(function (City $city): void {
            if ($city->offices()->exists()) {
                throw new AuthorizationException('لا يمكن إلغاء مدينة مرتبطة بمكتب.');
            }
        });
    }

    public function offices(): HasMany
    {
        return $this->hasMany(TransferOffice::class);
    }
}
