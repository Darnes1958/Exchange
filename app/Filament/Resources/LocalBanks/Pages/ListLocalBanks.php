<?php

namespace App\Filament\Resources\LocalBanks\Pages;

use App\Filament\Resources\LocalBanks\LocalBankResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLocalBanks extends ListRecords
{
    protected static string $resource = LocalBankResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
