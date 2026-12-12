<?php

namespace App\Filament\Resources\VisaSupplierVouchers\Pages;

use App\Filament\Resources\VisaSupplierVouchers\VisaSupplierVoucherResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVisaSupplierVouchers extends ListRecords
{
    protected static string $resource = VisaSupplierVoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
