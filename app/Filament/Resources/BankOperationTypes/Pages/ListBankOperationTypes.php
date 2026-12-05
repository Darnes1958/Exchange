<?php

namespace App\Filament\Resources\BankOperationTypes\Pages;

use App\Filament\Resources\BankOperationTypes\BankOperationTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBankOperationTypes extends ListRecords
{
    protected static string $resource = BankOperationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
