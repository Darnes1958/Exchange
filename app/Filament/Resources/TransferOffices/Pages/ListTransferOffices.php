<?php

namespace App\Filament\Resources\TransferOffices\Pages;

use App\Filament\Resources\TransferOffices\TransferOfficeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTransferOffices extends ListRecords
{
    protected static string $resource = TransferOfficeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
