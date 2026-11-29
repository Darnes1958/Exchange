<?php

namespace App\Filament\Resources\ExternalTransfers\Pages;

use App\Filament\Resources\ExternalTransfers\ExternalTransferResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewExternalTransfer extends ViewRecord
{
    protected static string $resource = ExternalTransferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            ExternalTransferResource::receiveAction(),
            ExternalTransferResource::cancelAction(),
        ];
    }
}
