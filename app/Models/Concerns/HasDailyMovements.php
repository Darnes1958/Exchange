<?php

namespace App\Models\Concerns;

use App\Models\DailyMovement;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

trait HasDailyMovements
{
    public function dailyMovements(): MorphMany
    {
        return $this->morphMany(DailyMovement::class, 'movable');
    }

    public function dailyMovement(): MorphOne
    {
        return $this->morphOne(DailyMovement::class, 'movable')->oldestOfMany();
    }
}
