<?php

namespace App\Models;

use App\Enums\BankOperationEffect;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class BankOperationType extends CompanyModel
{
    protected $fillable = [
        'name',
        'effect',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::saving(function (BankOperationType $type): void {
            $type->name = trim((string) $type->name);

            $taken = static::query()
                ->where('name', $type->name)
                ->when($type->exists, fn ($query) => $query->whereKeyNot($type->getKey()))
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages([
                    'name' => 'هذا النوع موجود.',
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'effect' => BankOperationEffect::class,
            'is_active' => 'boolean',
        ];
    }

    public function operations(): HasMany
    {
        return $this->hasMany(BankOperation::class);
    }

    public function optionLabel(): string
    {
        $effect = $this->effect instanceof BankOperationEffect
            ? $this->effect->label()
            : '';

        return trim($this->name.' — '.$effect, ' —');
    }
}
