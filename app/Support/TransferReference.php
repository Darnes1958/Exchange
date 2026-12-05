<?php

namespace App\Support;

use App\Enums\InternalTransferDirection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class TransferReference
{
    /**
     * @param  class-string<Model>  $model
     */
    public static function issue(string $letter, string $model): string
    {
        $prefix = self::prefix($letter);
        $max = 0;

        $references = $model::query()
            ->where('direction', InternalTransferDirection::Outgoing->value)
            ->where('reference', 'like', $prefix.'%')
            ->lockForUpdate()
            ->pluck('reference');

        foreach ($references as $reference) {
            $suffix = substr((string) $reference, strlen($prefix));

            if (preg_match('/^\d+$/', $suffix) === 1) {
                $max = max($max, (int) $suffix);
            }
        }

        return $prefix.($max + 1);
    }

    /**
     * @param  class-string<Model>  $model
     */
    public static function peek(string $letter, string $model): string
    {
        return self::issue($letter, $model);
    }

    public static function prefix(string $letter, ?Carbon $date = null): string
    {
        $date ??= now();
        $days = ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'];

        return strtoupper($letter).$days[$date->dayOfWeek].'-'.$date->format('d').'-'.$date->format('m').'-';
    }

    public static function markup(string $reference): string
    {
        return '<span dir="ltr" style="display:inline-block">'.e($reference).'</span>';
    }
}
