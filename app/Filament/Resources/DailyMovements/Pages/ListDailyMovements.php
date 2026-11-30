<?php

namespace App\Filament\Resources\DailyMovements\Pages;

use App\Enums\DailyMovementPrefix;
use App\Filament\Resources\DailyMovements\DailyMovementResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListDailyMovements extends ListRecords
{
    protected static string $resource = DailyMovementResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('الكل'),
            'cashiers' => Tab::make('الصرافون')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('prefix', DailyMovementPrefix::Cashier->value)),
            'managers' => Tab::make('المديرون')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('prefix', DailyMovementPrefix::Manager->value)),
        ];
    }
}
