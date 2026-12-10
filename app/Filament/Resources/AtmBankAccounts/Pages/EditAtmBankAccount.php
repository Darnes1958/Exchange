<?php

namespace App\Filament\Resources\AtmBankAccounts\Pages;

use App\Filament\Resources\AtmBankAccounts\AtmBankAccountResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditAtmBankAccount extends EditRecord
{
    protected static string $resource = AtmBankAccountResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->getRecord()->ensureFixedBalances();

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }
}
