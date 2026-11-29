<?php

namespace App\Filament\Resources\ExternalOffices\Pages;

use App\Filament\Resources\ExternalOffices\ExternalOfficeResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewExternalOffice extends ViewRecord
{
    protected static string $resource = ExternalOfficeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            ExternalOfficeResource::cancelAction(),
        ];
    }
}
