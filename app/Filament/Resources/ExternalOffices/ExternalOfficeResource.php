<?php

namespace App\Filament\Resources\ExternalOffices;

use App\Filament\Concerns\ShowsInCashierDataLists;
use App\Filament\Forms\CountrySelect;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\ExternalOffices\Pages\CreateExternalOffice;
use App\Filament\Resources\ExternalOffices\Pages\EditExternalOffice;
use App\Filament\Resources\ExternalOffices\Pages\ListExternalOffices;
use App\Filament\Resources\ExternalOffices\Pages\ViewExternalOffice;
use App\Filament\Resources\ExternalOffices\RelationManagers\ExternalOfficeBalancesRelationManager;
use App\Models\Country;
use App\Models\Currency;
use App\Models\ExternalOffice;
use App\Models\ExternalOfficeBalance;
use App\Support\CashierScreen;
use App\Support\OpeningPhase;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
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

    protected static ?int $cashierNavigationSort = 25;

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
            Repeater::make('balances')
                ->label('أرصدة العملات')
                ->helperText('الرصيد الحالي ناتج الرصيد المنقول والحوالات، ولا يُعدَّل يدوياً. الرصيد المنقول وسعر التكلفة يُعدَّلان في مرحلة الرصيد الإفتتاحي فقط، ثم يُقفلان على الجميع. المكتب الخارجي بالعملات الأجنبية فقط.')
                ->relationship()
                ->addActionLabel('إضافة عملة')
                ->deletable(fn (): bool => static::canAdjustCarriedBalance())
                ->reorderable(false)
                ->columnSpanFull()
                ->table([
                    TableColumn::make('العملة')->markAsRequired(),
                    TableColumn::make('الرصيد المنقول'),
                    TableColumn::make('الرصيد الحالي'),
                    TableColumn::make('سعر التكلفة'),
                ])
                ->components([
                    Select::make('currency_id')
                        ->label('العملة')
                        ->hiddenLabel()
                        ->allowHtml()
                        ->options(fn (): array => Currency::query()
                            ->where('code', '!=', 'LYD')
                            ->orderBy('id')
                            ->get()
                            ->mapWithKeys(fn (Currency $currency): array => [
                                $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
                            ])
                            ->all())
                        ->searchable()
                        ->required()
                        ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    TextInput::make('opening_balance')
                        ->label('الرصيد المنقول')
                        ->hiddenLabel()
                        ->numeric()
                        ->default(0)
                        ->live(onBlur: true)
                        ->disabled(fn (string $operation): bool => $operation === 'view' || ! static::canAdjustCarriedBalance())
                        ->dehydrated(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance())
                        ->required(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance()),
                    TextInput::make('balance')
                        ->label('الرصيد الحالي')
                        ->hiddenLabel()
                        ->numeric()
                        ->disabled()
                        ->dehydrated(false)
                        ->default(0),
                    TextInput::make('cost_price')
                        ->label('سعر التكلفة')
                        ->hiddenLabel()
                        ->numeric()
                        ->minValue(0)
                        ->step(0.000001)
                        ->visible(fn (): bool => ! CashierScreen::isCashier())
                        ->disabled(fn (string $operation, Get $get, mixed $record): bool => static::costPriceIsLocked($operation, $get, $record))
                        ->dehydrated(fn (string $operation, Get $get, mixed $record): bool => $operation !== 'view' && ! static::costPriceIsLocked($operation, $get, $record) && ! CashierScreen::isCashier())
                        ->required(fn (string $operation, Get $get, mixed $record): bool => $operation !== 'view' && ! static::costPriceIsLocked($operation, $get, $record) && ! CashierScreen::isCashier()),
                ]),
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

    protected static function canAdjustCarriedBalance(): bool
    {
        return OpeningPhase::canEditOpeningBalances();
    }

    protected static function costPriceIsLocked(string $operation, Get $get, mixed $record): bool
    {
        if ($operation === 'view' || ! static::canAdjustCarriedBalance()) {
            return true;
        }

        $balanceId = $record instanceof ExternalOfficeBalance ? $record->getKey() : $get('id');

        if (blank($balanceId)) {
            return false;
        }

        $stored = ExternalOfficeBalance::query()->whereKey($balanceId)->first(['opening_balance']);

        if (! $stored instanceof ExternalOfficeBalance) {
            return false;
        }

        return round((float) $get('opening_balance'), 3) === round((float) $stored->opening_balance, 3);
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
