<?php

namespace App\Filament\Resources\AtmWithdrawals\Pages;

use App\Filament\Resources\AtmWithdrawals\AtmWithdrawalResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAtmWithdrawals extends ListRecords
{
    protected static string $resource = AtmWithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
