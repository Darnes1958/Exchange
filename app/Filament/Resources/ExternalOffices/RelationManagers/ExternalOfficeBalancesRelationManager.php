<?php

namespace App\Filament\Resources\ExternalOffices\RelationManagers;

use App\Support\CashierScreen;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ExternalOfficeBalancesRelationManager extends RelationManager
{
    protected static string $relationship = 'balances';

    protected static ?string $title = 'أرصدة العملات';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('currency.code')->label('العملة'),
                TextColumn::make('currency.name')->label('الاسم'),
                TextColumn::make('opening_balance')->label('الرصيد المنقول')->numeric(decimalPlaces: 3),
                TextColumn::make('balance')->label('الرصيد الحالي')->numeric(decimalPlaces: 3),
                TextColumn::make('cost_price')
                    ->label('سعر التكلفة')
                    ->numeric(decimalPlaces: 6)
                    ->visible(fn (): bool => ! CashierScreen::isCashier()),
            ])
            ->defaultSort('id')
            ->headerActions([])
            ->recordActions([]);
    }
}
