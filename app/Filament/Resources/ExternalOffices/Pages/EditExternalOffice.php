<?php

namespace App\Filament\Resources\ExternalOffices\Pages;

use App\Filament\Resources\ExternalOffices\ExternalOfficeResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditExternalOffice extends EditRecord
{
    protected static string $resource = ExternalOfficeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            ExternalOfficeResource::cancelAction(),
        ];
    }
}
