<?php

namespace App\Models;

use App\Enums\DailyMovementActor;
use App\Enums\DailyMovementKind;
use App\Enums\DailyMovementPrefix;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DailyMovement extends CompanyModel
{
    protected $fillable = [
        'work_day_id',
        'branch_id',
        'actor_type',
        'user_id',
        'user_name',
        'cashier_vault_id',
        'prefix',
        'sequence',
        'serial',
        'kind',
        'title',
        'amount',
        'movable_type',
        'movable_id',
    ];

    protected function casts(): array
    {
        return [
            'actor_type' => DailyMovementActor::class,
            'prefix' => DailyMovementPrefix::class,
            'kind' => DailyMovementKind::class,
            'sequence' => 'integer',
            'amount' => 'decimal:3',
        ];
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashierVault(): BelongsTo
    {
        return $this->belongsTo(CashierVault::class);
    }

    public function movable(): MorphTo
    {
        return $this->morphTo();
    }
}
