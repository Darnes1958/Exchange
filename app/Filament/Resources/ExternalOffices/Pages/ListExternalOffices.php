<?php

namespace App\Filament\Resources\ExternalOffices\Pages;

use App\Filament\Resources\ExternalOffices\ExternalOfficeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExternalOffices extends ListRecords
{
    protected static string $resource = ExternalOfficeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
