<?php

namespace App\Filament\Resources\AtmWithdrawals\Pages;

use App\Filament\Resources\AtmWithdrawals\AtmWithdrawalResource;
use App\Models\AtmWithdrawal;
use Filament\Resources\Pages\ViewRecord;

class ViewAtmWithdrawal extends ViewRecord
{
    protected static string $resource = AtmWithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        /** @var AtmWithdrawal $record */
        $record = $this->getRecord();

        return array_values(array_filter([
            AtmWithdrawalResource::canSettleCash($record) ? AtmWithdrawalResource::deliverCashAction() : null,
        ]));
    }
}
