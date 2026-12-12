<?php

namespace App\Filament\Resources\VisaCards\Pages;

use App\Filament\Resources\VisaCards\VisaCardResource;
use Filament\Resources\Pages\ViewRecord;

class ViewVisaCard extends ViewRecord
{
    protected static string $resource = VisaCardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            VisaCardResource::deliveryAction(),
            VisaCardResource::lostFeeAction(),
            VisaCardResource::matchAction(),
            VisaCardResource::reserveAction(),
            VisaCardResource::depositAction(),
            VisaCardResource::sellAction(),
            VisaCardResource::withdrawAction(),
        ];
    }
}
