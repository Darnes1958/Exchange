<?php

namespace App\Filament\Resources\AtmBankAccounts\Pages;

use App\Filament\Resources\AtmBankAccounts\AtmBankAccountResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAtmBankAccounts extends ListRecords
{
    protected static string $resource = AtmBankAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
