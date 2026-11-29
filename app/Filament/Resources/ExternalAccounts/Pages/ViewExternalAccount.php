<?php

namespace App\Filament\Resources\ExternalAccounts\Pages;

use App\Filament\Resources\ExternalAccounts\ExternalAccountResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewExternalAccount extends ViewRecord
{
    protected static string $resource = ExternalAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
