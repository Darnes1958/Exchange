<?php

namespace App\Filament\Resources\LocalBanks\Pages;

use App\Filament\Resources\LocalBanks\LocalBankResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLocalBank extends CreateRecord
{
    protected static string $resource = LocalBankResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('edit');
    }
}
