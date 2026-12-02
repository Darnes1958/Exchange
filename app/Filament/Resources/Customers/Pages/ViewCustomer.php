<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CustomerResource::statementAction()
                ->visible(fn (): bool => $this->record instanceof Customer && ! $this->record->is_general),
            EditAction::make(),
            CustomerResource::cancelAction(),
        ];
    }
}
