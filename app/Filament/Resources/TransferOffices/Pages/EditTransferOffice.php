<?php

namespace App\Filament\Resources\TransferOffices\Pages;

use App\Filament\Resources\TransferOffices\TransferOfficeResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditTransferOffice extends EditRecord
{
    protected static string $resource = TransferOfficeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            TransferOfficeResource::cancelAction(),
        ];
    }
}
