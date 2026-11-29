<?php

namespace App\Filament\Resources\VisaBanks\Pages;

use App\Filament\Resources\VisaBanks\VisaBankResource;
use Filament\Resources\Pages\EditRecord;

class EditVisaBank extends EditRecord
{
    protected static string $resource = VisaBankResource::class;

    protected function getHeaderActions(): array
    {
        return [
            VisaBankResource::cancelAction(),
        ];
    }
}
