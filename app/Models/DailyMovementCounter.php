<?php

namespace App\Models;

use App\Enums\DailyMovementPrefix;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyMovementCounter extends CompanyModel
{
    protected $fillable = [
        'work_day_id',
        'user_id',
        'prefix',
        'last_sequence',
    ];

    protected function casts(): array
    {
        return [
            'prefix' => DailyMovementPrefix::class,
            'last_sequence' => 'integer',
        ];
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }
}
