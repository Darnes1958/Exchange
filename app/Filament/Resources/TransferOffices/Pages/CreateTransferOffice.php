<?php

namespace App\Filament\Resources\TransferOffices\Pages;

use App\Filament\Resources\TransferOffices\TransferOfficeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTransferOffice extends CreateRecord
{
    protected static string $resource = TransferOfficeResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['balance'] = 0;

        return $data;
    }
}
