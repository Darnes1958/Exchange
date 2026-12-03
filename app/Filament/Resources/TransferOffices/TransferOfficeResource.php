<?php

namespace App\Filament\Resources\TransferOffices;

use App\Filament\Concerns\ShowsInCashierDataLists;
use App\Filament\Forms\CitySelect;
use App\Filament\Forms\TextInput;
use App\Support\CashierScreen;
use App\Filament\Resources\TransferOffices\Pages\CreateTransferOffice;
use App\Filament\Resources\TransferOffices\Pages\EditTransferOffice;
use App\Filament\Resources\TransferOffices\Pages\ListTransferOffices;
use App\Filament\Resources\TransferOffices\Pages\ViewTransferOffice;
use App\Models\TransferOffice;
use App\Support\OpeningPhase;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TransferOfficeResource extends Resource
{
    use ShowsInCashierDataLists;

    protected static ?string $model = TransferOffice::class;

    protected static ?string $navigationLabel = 'المكاتب الداخلية';

    protected static ?string $modelLabel = 'مكتب داخلي';

    protected static ?string $pluralModelLabel = 'المكاتب الداخلية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    protected static string|\UnitEnum|null $navigationGroup = 'الحوالات';

    protected static ?int $navigationSort = 4;

    protected static ?int $cashierNavigationSort = 24;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof TransferOffice && $record->transfers()->doesntExist();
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

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم المكتب')
                ->required()
                ->maxLength(255),
            CitySelect::make(),
            TextInput::make('opening_balance')
                ->label('الرصيد المنقول')
                ->numeric()
                ->default(0)
                ->live(onBlur: true)
                ->helperText('الرصيد بالدينار الليبي. الرصيد الحالي ناتج الرصيد المنقول والحوالات، ولا يُعدَّل يدوياً. الرصيد المنقول وسعر التكلفة يُعدَّلان في مرحلة الرصيد الإفتتاحي فقط، ثم يُقفلان على الجميع.')
                ->disabled(fn (string $operation): bool => $operation === 'view' || ! static::canAdjustCarriedBalance())
                ->dehydrated(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance())
                ->required(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance()),
            TextInput::make('balance')
                ->label('الرصيد الحالي')
                ->numeric()
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (string $operation): bool => $operation !== 'create')
                ->extraInputAttributes(['data-number-decimals' => '3']),
            TextInput::make('cost_price')
                ->label('سعر التكلفة')
                ->numeric()
                ->minValue(0)
                ->step(0.000001)
                ->visible(fn (): bool => ! CashierScreen::isCashier())
                ->disabled(fn (string $operation, Get $get, ?TransferOffice $record): bool => static::costPriceIsLocked($operation, $get, $record))
                ->dehydrated(fn (string $operation, Get $get, ?TransferOffice $record): bool => $operation !== 'view' && ! static::costPriceIsLocked($operation, $get, $record) && ! CashierScreen::isCashier())
                ->required(fn (string $operation, Get $get, ?TransferOffice $record): bool => $operation !== 'view' && ! static::costPriceIsLocked($operation, $get, $record) && ! CashierScreen::isCashier()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('المكتب')->searchable(),
                TextColumn::make('city.name')->label('المدينة')->searchable(),
                TextColumn::make('opening_balance')->label('الرصيد المنقول')->numeric(decimalPlaces: 3),
                TextColumn::make('balance')->label('الرصيد الحالي')->numeric(decimalPlaces: 3),
                TextColumn::make('cost_price')
                    ->label('سعر التكلفة')
                    ->numeric(decimalPlaces: 6)
                    ->visible(fn (): bool => ! CashierScreen::isCashier()),
            ])
            ->defaultSort('name')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('city');
    }

    protected static function canAdjustCarriedBalance(): bool
    {
        return OpeningPhase::canEditOpeningBalances();
    }

    protected static function costPriceIsLocked(string $operation, Get $get, ?TransferOffice $record): bool
    {
        if ($operation === 'view' || ! static::canAdjustCarriedBalance()) {
            return true;
        }

        if (! $record instanceof TransferOffice || ! $record->exists) {
            return false;
        }

        return round((float) $get('opening_balance'), 3) === round((float) $record->opening_balance, 3);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransferOffices::route('/'),
            'create' => CreateTransferOffice::route('/create'),
            'view' => ViewTransferOffice::route('/{record}'),
            'edit' => EditTransferOffice::route('/{record}/edit'),
        ];
    }
}
