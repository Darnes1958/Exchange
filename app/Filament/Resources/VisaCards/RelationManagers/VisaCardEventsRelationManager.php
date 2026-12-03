<?php

namespace App\Filament\Resources\VisaCards\RelationManagers;

use App\Enums\VisaCardEventType;
use App\Enums\VisaCardSettlement;
use App\Enums\VisaCardStage;
use App\Support\CashierScreen;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VisaCardEventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'المراحل والحركات';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('event_date')->label('التاريخ')->date('Y-m-d'),
                TextColumn::make('type')
                    ->label('النوع')
                    ->formatStateUsing(fn (VisaCardEventType|string|null $state): string => $state instanceof VisaCardEventType
                        ? $state->label()
                        : (VisaCardEventType::tryFrom((string) $state)?->label() ?? (string) $state)),
                TextColumn::make('stage')
                    ->label('المرحلة')
                    ->formatStateUsing(fn (VisaCardStage|string|null $state): string => $state instanceof VisaCardStage
                        ? $state->label()
                        : (VisaCardStage::tryFrom((string) $state)?->label() ?? (string) $state)),
                TextColumn::make('lyd_amount')->label('المبلغ د.ل')->numeric(decimalPlaces: 3),
                TextColumn::make('usd_amount')->label('الدولار')->numeric(decimalPlaces: 3),
                TextColumn::make('commission')->label('العمولة')->numeric(decimalPlaces: 3),
                TextColumn::make('net_usd')->label('الصافي $')->numeric(decimalPlaces: 3),
                TextColumn::make('settlement')
                    ->label('الدفع')
                    ->formatStateUsing(fn (VisaCardSettlement|string|null $state): string => $state instanceof VisaCardSettlement
                        ? $state->label()
                        : (VisaCardSettlement::tryFrom((string) $state)?->label() ?? '')),
                TextColumn::make('sold_to')->label('المشتري'),
                TextColumn::make('profit')
                    ->label('الربح')
                    ->numeric(decimalPlaces: 3)
                    ->visible(fn (): bool => ! CashierScreen::isCashier()),
                TextColumn::make('user_name')->label('المستخدم'),
            ])
            ->defaultSort('id')
            ->headerActions([])
            ->recordActions([]);
    }
}
