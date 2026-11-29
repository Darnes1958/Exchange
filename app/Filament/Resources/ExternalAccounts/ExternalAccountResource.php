<?php

namespace App\Filament\Resources\ExternalAccounts;

use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\CountrySelect;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\ExternalAccounts\Pages\CreateExternalAccount;
use App\Filament\Resources\ExternalAccounts\Pages\EditExternalAccount;
use App\Filament\Resources\ExternalAccounts\Pages\ListExternalAccounts;
use App\Filament\Resources\ExternalAccounts\Pages\ViewExternalAccount;
use App\Models\Country;
use App\Models\Currency;
use App\Models\ExternalAccount;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ExternalAccountResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = ExternalAccount::class;

    protected static ?string $navigationLabel = 'حسابات خارجية';

    protected static ?string $modelLabel = 'حساب خارجي';

    protected static ?string $pluralModelLabel = 'حسابات خارجية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static string|\UnitEnum|null $navigationGroup = 'المصارف';

    protected static ?int $navigationSort = 2;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof ExternalAccount && $record->movements()->doesntExist();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('country')->orderBy('sort_order')->orderBy('name');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم الحساب')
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
                ->helperText('الرصيد الحالي ناتج الرصيد المنقول وحركات الإيداع والسحب، ولا يُعدَّل يدوياً. الحساب الخارجي بالعملات الأجنبية فقط.')
                ->relationship()
                ->addActionLabel('إضافة عملة')
                ->deletable(fn (): bool => static::canAdjustCarriedBalance())
                ->reorderable(false)
                ->columnSpanFull()
                ->table([
                    TableColumn::make('العملة')->markAsRequired(),
                    TableColumn::make('الرصيد المنقول'),
                    TableColumn::make('الرصيد الحالي'),
                ])
                ->components([
                    Select::make('currency_id')
                        ->label('العملة')
                        ->hiddenLabel()
                        ->allowHtml()
                        ->options(fn (): array => Currency::query()
                            ->where('code', '!=', 'LYD')
                            ->orderBy('code')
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
                        ->minValue(0)
                        ->default(0)
                        ->disabled(fn (string $operation): bool => $operation === 'view' || ! static::canAdjustCarriedBalance())
                        ->dehydrated(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance())
                        ->required(fn (string $operation): bool => $operation !== 'view' && static::canAdjustCarriedBalance()),
                    TextInput::make('current_balance')
                        ->label('الرصيد الحالي')
                        ->hiddenLabel()
                        ->numeric()
                        ->disabled()
                        ->dehydrated(false)
                        ->default(0),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('الحساب')->searchable(),
                TextColumn::make('country.name')
                    ->label('الدولة')
                    ->formatStateUsing(fn (?string $state, ExternalAccount $record): string => $record->country instanceof Country
                        ? $record->country->label()
                        : (string) $state),
                TextColumn::make('balances_count')->counts('balances')->label('عدد العملات'),
                IconColumn::make('is_active')->label('نشط')->boolean(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    protected static function canAdjustCarriedBalance(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canAdjustCarriedBalance();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExternalAccounts::route('/'),
            'create' => CreateExternalAccount::route('/create'),
            'view' => ViewExternalAccount::route('/{record}'),
            'edit' => EditExternalAccount::route('/{record}/edit'),
        ];
    }
}
