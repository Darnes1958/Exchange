<?php

namespace App\Filament\Resources\VisaBanks\Pages;

use App\Filament\Resources\VisaBanks\VisaBankResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVisaBanks extends ListRecords
{
    protected static string $resource = VisaBankResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
