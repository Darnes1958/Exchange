<?php

namespace App\Filament\Resources\BankOperationTypes\Pages;

use App\Filament\Resources\BankOperationTypes\BankOperationTypeResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditBankOperationType extends EditRecord
{
    protected static string $resource = BankOperationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
