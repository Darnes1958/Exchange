<?php

namespace App\Filament\Resources\ExternalOffices;

use App\Filament\Concerns\ShowsInCashierDataLists;
use App\Filament\Forms\CountrySelect;
use App\Filament\Forms\TextInput;
use App\Models\Country;
use App\Filament\Resources\ExternalOffices\Pages\CreateExternalOffice;
use App\Filament\Resources\ExternalOffices\Pages\EditExternalOffice;
use App\Filament\Resources\ExternalOffices\Pages\ListExternalOffices;
use App\Filament\Resources\ExternalOffices\Pages\ViewExternalOffice;
use App\Filament\Resources\ExternalOffices\RelationManagers\ExternalOfficeBalancesRelationManager;
use App\Models\ExternalOffice;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ExternalOfficeResource extends Resource
{
    use ShowsInCashierDataLists;

    protected static ?string $model = ExternalOffice::class;

    protected static ?string $navigationLabel = 'المكاتب الخارجية';

    protected static ?string $modelLabel = 'مكتب خارجي';

    protected static ?string $pluralModelLabel = 'المكاتب الخارجية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static string|\UnitEnum|null $navigationGroup = 'الحوالات';

    protected static ?int $navigationSort = 3;

    protected static ?int $cashierNavigationSort = 5;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof ExternalOffice && $record->transfers()->doesntExist();
    }

    public static function cancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->requiresConfirmation()
            ->modalHeading('إلغاء المكتب')
            ->modalDescription('لا يمكن إلغاء مكتب له حوالات.')
            ->modalSubmitActionLabel('إلغاء');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['country', 'balances.currency']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم المكتب')
                ->required()
                ->maxLength(255),
            CountrySelect::make(),
            Toggle::make('is_active')
                ->label('نشط')
                ->default(true),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('المكتب')->searchable(),
                TextColumn::make('country.name')
                    ->label('الدولة')
                    ->formatStateUsing(fn (?string $state, ExternalOffice $record): string => $record->country instanceof Country
                        ? $record->country->label()
                        : (string) $state)
                    ->searchable(),
                TextColumn::make('balances_summary')
                    ->label('الأرصدة')
                    ->state(fn (ExternalOffice $record): string => $record->balancesSummary()),
                IconColumn::make('is_active')->label('نشط')->boolean(),
            ])
            ->defaultSort('name')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ExternalOfficeBalancesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExternalOffices::route('/'),
            'create' => CreateExternalOffice::route('/create'),
            'view' => ViewExternalOffice::route('/{record}'),
            'edit' => EditExternalOffice::route('/{record}/edit'),
        ];
    }
}
