<?php

namespace App\Filament\Resources\VisaBanks\Pages;

use App\Filament\Resources\VisaBanks\VisaBankResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVisaBank extends CreateRecord
{
    protected static string $resource = VisaBankResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('edit');
    }
}
