<?php

namespace App\Support;

use App\Models\WorkDay;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class WorkDayGate
{
    public static function stale(): ?WorkDay
    {
        $connection = (new WorkDay)->getConnectionName();

        if (! Schema::connection($connection)->hasTable('work_days')) {
            return null;
        }

        $day = WorkDay::current();

        if (! $day instanceof WorkDay) {
            return null;
        }

        if ($day->work_date?->toDateString() === now()->toDateString()) {
            return null;
        }

        return $day;
    }

    public static function blocksOperations(): bool
    {
        return self::stale() instanceof WorkDay;
    }

    public static function message(?WorkDay $day = null): string
    {
        $day ??= self::stale();
        $openDate = $day?->work_date?->toDateString() ?? '—';

        return 'تاريخ اليوم '.now()->toDateString().' لا يطابق تاريخ العمل المفتوح '.$openDate.'. تتوقف العمليات المالية للصراف والمدير حتى تُسلَّم العهد، ويُقفَل العمل السابق، ويُفتتح العمل الجديد.';
    }

    public static function assertToday(): void
    {
        $day = self::stale();

        if (! $day instanceof WorkDay) {
            return;
        }

        throw ValidationException::withMessages([
            'work_date' => self::message($day),
        ]);
    }
}
