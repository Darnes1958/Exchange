<?php

namespace App\Filament\Resources\ExternalAccounts\Pages;

use App\Filament\Resources\ExternalAccounts\ExternalAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListExternalAccounts extends ListRecords
{
    protected static string $resource = ExternalAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
