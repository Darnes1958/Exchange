<?php

namespace App\Filament\Resources\AtmMachines\Pages;

use App\Filament\Resources\AtmMachines\AtmMachineResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditAtmMachine extends EditRecord
{
    protected static string $resource = AtmMachineResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return AtmMachineResource::fillHiddenBranch($data);
    }
}
