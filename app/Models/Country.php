<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Country extends CompanyModel
{
    protected $fillable = [
        'name',
        'code',
    ];

    protected static function booted(): void
    {
        static::saving(function (Country $country): void {
            $country->code = strtoupper(trim((string) $country->code));
            $country->name = trim((string) $country->name);

            if (strlen($country->code) !== 2 || ! ctype_alpha($country->code)) {
                throw ValidationException::withMessages([
                    'code' => 'رمز الدولة حرفان لاتينيان.',
                ]);
            }

            $taken = static::query()
                ->where('code', $country->code)
                ->when($country->exists, fn ($query) => $query->whereKeyNot($country->getKey()))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'code' => 'رمز الدولة مستخدم.',
                ]);
            }
        });
    }

    public function offices(): HasMany
    {
        return $this->hasMany(ExternalOffice::class);
    }

    public function flag(): string
    {
        return static::flagFor($this->code);
    }

    public function label(): string
    {
        return trim($this->flag().' '.$this->name);
    }

    public static function flagFor(string $code): string
    {
        $code = strtoupper(trim($code));

        if (strlen($code) !== 2 || ! ctype_alpha($code)) {
            return '';
        }

        $flag = '';

        foreach (str_split($code) as $letter) {
            $flag .= mb_chr(127397 + ord($letter), 'UTF-8');
        }

        return $flag;
    }
}
