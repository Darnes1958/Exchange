<?php

namespace App\Filament\Resources\AtmBankAccounts\Pages;

use App\Filament\Resources\AtmBankAccounts\AtmBankAccountResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAtmBankAccount extends ViewRecord
{
    protected static string $resource = AtmBankAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
        ];
    }
}
