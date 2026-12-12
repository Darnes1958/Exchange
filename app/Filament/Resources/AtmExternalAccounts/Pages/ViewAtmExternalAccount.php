<?php

namespace App\Filament\Resources\AtmExternalAccounts\Pages;

use App\Filament\Resources\AtmExternalAccounts\AtmExternalAccountResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAtmExternalAccount extends ViewRecord
{
    protected static string $resource = AtmExternalAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
