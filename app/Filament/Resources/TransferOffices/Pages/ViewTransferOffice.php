<?php

namespace App\Filament\Resources\TransferOffices\Pages;

use App\Filament\Resources\TransferOffices\TransferOfficeResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTransferOffice extends ViewRecord
{
    protected static string $resource = TransferOfficeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            TransferOfficeResource::cancelAction(),
        ];
    }
}
