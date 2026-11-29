<?php

namespace App\Filament\Resources\VisaSuppliers\Pages;

use App\Filament\Resources\VisaSuppliers\VisaSupplierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVisaSuppliers extends ListRecords
{
    protected static string $resource = VisaSupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
