<?php

namespace App\Filament\Resources\LocalBanks\Pages;

use App\Filament\Resources\LocalBanks\LocalBankResource;
use Filament\Resources\Pages\EditRecord;

class EditLocalBank extends EditRecord
{
    protected static string $resource = LocalBankResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LocalBankResource::cancelAction(),
        ];
    }
}
