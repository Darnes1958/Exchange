<?php

namespace App\Filament\Resources\ExternalOffices\RelationManagers;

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
                TextColumn::make('balance')->label('الرصيد')->numeric(decimalPlaces: 3),
            ])
            ->defaultSort('id')
            ->headerActions([])
            ->recordActions([]);
    }
}
