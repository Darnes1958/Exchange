<?php

namespace App\Filament\Resources\AtmExternalAccounts;

use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\AtmExternalAccounts\Pages\CreateAtmExternalAccount;
use App\Filament\Resources\AtmExternalAccounts\Pages\EditAtmExternalAccount;
use App\Filament\Resources\AtmExternalAccounts\Pages\ListAtmExternalAccounts;
use App\Filament\Resources\AtmExternalAccounts\Pages\ViewAtmExternalAccount;
use App\Models\AtmExternalAccount;
use App\Models\Currency;
use App\Models\User;
use App\Support\OpeningPhase;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class AtmExternalAccountResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = AtmExternalAccount::class;

    protected static ?string $navigationLabel = 'حسابات خارجية (ماكينات)';

    protected static ?string $modelLabel = 'حساب ماكينة خارجي';

    protected static ?string $pluralModelLabel = 'حسابات خارجية (ماكينات)';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-europe-africa';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

    protected static ?int $navigationSort = 2;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof AtmExternalAccount
            && $record->machine()->doesntExist()
            && $record->settlements()->doesntExist()
            && $record->fundings()->doesntExist();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('machine');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('اسم الحساب')
                ->required()
                ->maxLength(255),
            Select::make('atm_machine_id')
                ->label('الماكينة المرتبطة')
                ->options(function (?AtmExternalAccount $record): array {
                    $user = Auth::user();
                    $account = $record instanceof AtmExternalAccount
                        ? $record
                        : new AtmExternalAccount;

                    return $account->machineOptionsFor($user instanceof User ? $user : null);
                })
                ->searchable()
                ->nullable()
                ->native(false)
                ->dehydrated()
                ->afterStateHydrated(function (Set $set, ?AtmExternalAccount $record): void {
                    $set('atm_machine_id', $record?->machine?->getKey());
                })
                ->helperText('كل حساب خارجي يُربط بماكينة واحدة فقط. يمكن أيضاً الربط من شاشة الماكينة.'),
            Toggle::make('is_active')
                ->label('نشط')
                ->default(true),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
            Repeater::make('balances')
                ->label('أرصدة العملات')
                ->helperText('عملات الحساب ثابتة: الدولار واليورو، وتُضاف تلقائياً عند الإنشاء. الرصيد الحالي ناتج الرصيد المنقول والحركات، ولا يُعدَّل يدوياً. الرصيد المنقول يُعدَّل في مرحلة الرصيد الإفتتاحي فقط. يُسمح بالمكشوف عند التحويل للمكاتب الخارجية.')
                ->relationship()
                ->default(fn (): array => AtmExternalAccount::defaultBalanceFormRows())
                ->addable(false)
                ->deletable(false)
                ->reorderable(false)
                ->columnSpanFull()
                ->mutateRelationshipDataBeforeCreateUsing(function (): ?array {
                    return null;
                })
                ->table([
                    TableColumn::make('العملة'),
                    TableColumn::make('الرصيد المنقول'),
                    TableColumn::make('الرصيد الحالي'),
                ])
                ->components([
                    Hidden::make('currency_id')->required(),
                    Placeholder::make('currency_label')
                        ->hiddenLabel()
                        ->content(function (Get $get): HtmlString|string {
                            $currency = filled($get('currency_id'))
                                ? Currency::query()->find($get('currency_id'))
                                : null;

                            if (! $currency instanceof Currency) {
                                return '—';
                            }

                            return new HtmlString($currency->decoratedLabel($currency->code.' — '.$currency->name));
                        }),
                    TextInput::make('opening_balance')
                        ->label('الرصيد المنقول')
                        ->hiddenLabel()
                        ->numeric()
                        ->default(0)
                        ->live(onBlur: true)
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
                TextColumn::make('machine.name')
                    ->label('الماكينة')
                    ->placeholder('—'),
                TextColumn::make('balances_count')->counts('balances')->label('عدد العملات'),
                IconColumn::make('is_active')->label('نشط')->boolean(),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    protected static function canAdjustCarriedBalance(): bool
    {
        return OpeningPhase::canEditOpeningBalances();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAtmExternalAccounts::route('/'),
            'create' => CreateAtmExternalAccount::route('/create'),
            'view' => ViewAtmExternalAccount::route('/{record}'),
            'edit' => EditAtmExternalAccount::route('/{record}/edit'),
        ];
    }
}
