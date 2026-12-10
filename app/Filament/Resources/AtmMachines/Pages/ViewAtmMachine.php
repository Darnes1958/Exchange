<?php

namespace App\Filament\Resources\AtmMachines\Pages;

use App\Filament\Resources\AtmMachines\AtmMachineResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAtmMachine extends ViewRecord
{
    protected static string $resource = AtmMachineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
