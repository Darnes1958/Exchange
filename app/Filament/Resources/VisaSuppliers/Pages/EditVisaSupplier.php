<?php

namespace App\Filament\Resources\VisaSuppliers\Pages;

use App\Filament\Resources\VisaSuppliers\VisaSupplierResource;
use Filament\Resources\Pages\EditRecord;

class EditVisaSupplier extends EditRecord
{
    protected static string $resource = VisaSupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            VisaSupplierResource::cancelAction(),
        ];
    }
}
