<?php

namespace App\Filament\Resources\ExternalAccounts\Pages;

use App\Filament\Resources\ExternalAccounts\ExternalAccountResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditExternalAccount extends EditRecord
{
    protected static string $resource = ExternalAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
