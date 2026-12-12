<?php

namespace App\Filament\Resources\AtmExternalAccounts\Pages;

use App\Filament\Resources\AtmExternalAccounts\AtmExternalAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAtmExternalAccounts extends ListRecords
{
    protected static string $resource = AtmExternalAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
