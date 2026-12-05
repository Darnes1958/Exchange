<?php

namespace App\Filament\Resources\CustodyHandovers\Pages;

use App\Enums\CustodyMovement;
use App\Filament\Resources\CustodyHandovers\CustodyHandoverResource;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListCustodyHandovers extends ListRecords
{
    protected static string $resource = CustodyHandoverResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issue')
                ->label(CustodyMovement::Issue->label())
                ->icon('heroicon-o-arrow-down-tray')
                ->url(fn (): string => CustodyHandoverResource::getUrl('create', ['type' => CustodyMovement::Issue->value]))
                ->visible(fn (): bool => CustodyHandoverResource::canCreate() && ! WorkDayGate::blocksOperations()),
            Action::make('receive')
                ->label(CustodyMovement::Return->label())
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->url(fn (): string => CustodyHandoverResource::getUrl('create', ['type' => CustodyMovement::Return->value]))
                ->visible(fn (): bool => CustodyHandoverResource::canCreate()),
        ];
    }
}
