<?php

namespace App\Models;

use App\Enums\CustodyMovement;
use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustodyHandover extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'work_day_id',
        'type',
        'cashier_vault_id',
        'main_vault_id',
        'user_id',
        'user_name',
        'notes',
        'source_handover_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => CustodyMovement::class,
        ];
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function cashierVault(): BelongsTo
    {
        return $this->belongsTo(CashierVault::class);
    }

    public function mainVault(): BelongsTo
    {
        return $this->belongsTo(MainVault::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CustodyHandoverLine::class);
    }

    public function settlingReturns(): HasMany
    {
        return $this->hasMany(self::class, 'source_handover_id');
    }

    public function wasReceived(): bool
    {
        $type = $this->type instanceof CustodyMovement
            ? $this->type
            : CustodyMovement::tryFrom((string) $this->type);

        if ($type === CustodyMovement::Return) {
            return true;
        }

        if ($this->relationLoaded('settlingReturns')) {
            return $this->settlingReturns->isNotEmpty();
        }

        return $this->settlingReturns()->exists();
    }
}
