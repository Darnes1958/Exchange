<?php

namespace App\Filament\Resources\AtmMachines\Pages;

use App\Filament\Resources\AtmMachines\AtmMachineResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAtmMachine extends CreateRecord
{
    protected static string $resource = AtmMachineResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return AtmMachineResource::fillHiddenBranch($data);
    }
}
