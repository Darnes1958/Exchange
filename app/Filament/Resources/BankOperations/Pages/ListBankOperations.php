<?php

namespace App\Filament\Resources\BankOperations\Pages;

use App\Filament\Resources\BankOperations\BankOperationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBankOperations extends ListRecords
{
    protected static string $resource = BankOperationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
