<?php

namespace App\Filament\Resources\AtmMachines\Pages;

use App\Filament\Resources\AtmMachines\AtmMachineResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAtmMachines extends ListRecords
{
    protected static string $resource = AtmMachineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
