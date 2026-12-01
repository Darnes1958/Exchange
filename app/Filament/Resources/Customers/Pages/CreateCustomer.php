<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Currency;
use App\Models\Customer;
use App\Support\OpeningPhase;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected function afterCreate(): void
    {
        $customer = $this->getRecord();

        if (! $customer instanceof Customer || $customer->is_general) {
            return;
        }

        if (OpeningPhase::canEditOpeningBalances() || $customer->balances()->exists()) {
            return;
        }

        $currencyId = Currency::query()->where('code', 'LYD')->value('id');

        if ($currencyId === null) {
            return;
        }

        $customer->balances()->create([
            'currency_id' => $currencyId,
            'opening_balance' => 0,
        ]);
    }
}
