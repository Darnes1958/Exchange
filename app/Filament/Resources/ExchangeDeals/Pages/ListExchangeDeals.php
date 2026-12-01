<?php

namespace App\Filament\Resources\ExchangeDeals\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\ExchangeDeals\ExchangeDealResource;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class ListExchangeDeals extends ListRecords
{
    protected static string $resource = ExchangeDealResource::class;

    protected function makeTable(): Table
    {
        $user = Auth::user();

        if ($user instanceof User && $user->role === UserRole::Cashier) {
            return ExchangeDealResource::cashierJournalTable(Table::make($this));
        }

        return parent::makeTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->createAnother(false),
        ];
    }
}
