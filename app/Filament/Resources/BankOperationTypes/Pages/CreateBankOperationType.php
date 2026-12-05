<?php

namespace App\Filament\Resources\BankOperationTypes\Pages;

use App\Filament\Resources\BankOperationTypes\BankOperationTypeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBankOperationType extends CreateRecord
{
    protected static string $resource = BankOperationTypeResource::class;

    protected static bool $canCreateAnother = false;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
