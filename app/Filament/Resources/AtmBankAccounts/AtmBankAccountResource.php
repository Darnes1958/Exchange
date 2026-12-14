<?php

namespace App\Filament\Resources\AtmBankAccounts;

use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\AtmBankAccounts\Pages\CreateAtmBankAccount;
use App\Filament\Resources\AtmBankAccounts\Pages\EditAtmBankAccount;
use App\Filament\Resources\AtmBankAccounts\Pages\ListAtmBankAccounts;
use App\Filament\Resources\AtmBankAccounts\Pages\ViewAtmBankAccount;
use App\Models\AtmBankAccount;
use App\Models\AtmBankAccountBalance;
use App\Models\Currency;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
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
use Illuminate\Support\HtmlString;

class AtmBankAccountResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = AtmBankAccount::class;

    protected static ?string $navigationLabel = 'حسابات مصرفية (ماكينات)';

    protected static ?string $modelLabel = 'حساب ماكينات';

    protected static ?string $pluralModelLabel = 'حسابات مصرفية (ماكينات)';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

    protected static ?int $navigationSort = 1;

    public static function canDelete(Model $record): bool
    {
        return $record instanceof AtmBankAccount
            && $record->machines()->doesntExist()
            && $record->withdrawals()->doesntExist();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('bankBranch.bank');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('local_bank_id')
                ->label('المصرف')
                ->options(fn (): array => LocalBank::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all())
                ->dehydrated(false)
                ->live()
                ->searchable()
                ->preload()
                ->native(false)
                ->required()
                ->afterStateHydrated(function (Set $set, ?AtmBankAccount $record): void {
                    if ($record?->bankBranch instanceof LocalBankBranch) {
                        $set('local_bank_id', $record->bankBranch->local_bank_id);
                    }
                })
                ->afterStateUpdated(fn (Set $set) => $set('local_bank_branch_id', null)),
            Select::make('local_bank_branch_id')
                ->label('فرع المصرف')
                ->options(function (Get $get, ?AtmBankAccount $record): array {
                    $bankId = $get('local_bank_id') ?: $record?->bankBranch?->local_bank_id;

                    if (blank($bankId)) {
                        return [];
                    }

                    return LocalBankBranch::query()
                        ->where('local_bank_id', $bankId)
                        ->where(function (Builder $query) use ($record): void {
                            $query->where('is_active', true);

                            if ($record?->local_bank_branch_id) {
                                $query->orWhereKey($record->local_bank_branch_id);
                            }
                        })
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all();
                })
                ->visible(fn (Get $get): bool => filled($get('local_bank_id')))
                ->searchable()
                ->required()
                ->native(false),
            TextInput::make('name')
                ->label('اسم الحساب')
                ->required()
                ->maxLength(255),
            TextInput::make('account_number')
                ->label('رقم الحساب')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            Toggle::make('is_active')
                ->label('نشط')
                ->default(true),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
            Repeater::make('balances')
                ->label('أرصدة العملات')
                ->helperText('عملات حساب الماكينات ثابتة: الدينار والدولار واليورو، وتُضاف تلقائياً عند إنشاء الحساب. الرصيد الحالي ناتج الرصيد المنقول والحركات، ولا يُعدَّل يدوياً. الرصيد المنقول وسعر التكلفة يُعدَّلان في مرحلة الرصيد الإفتتاحي فقط.')
                ->relationship()
                ->default(fn (): array => AtmBankAccount::defaultBalanceFormRows())
                ->addable(false)
                ->deletable(false)
                ->reorderable(false)
                ->columnSpanFull()
                ->mutateRelationshipDataBeforeCreateUsing(function (): ?array {
                    // إنشاء الأرصدة الثابتة يتم عبر ensureFixedBalances فقط لتفادي التكرار.
                    return null;
                })
                ->table([
                    TableColumn::make('العملة'),
                    TableColumn::make('الرصيد المنقول'),
                    TableColumn::make('الرصيد الحالي'),
                    TableColumn::make('سعر التكلفة'),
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
                    TextInput::make('cost_price')
                        ->label('سعر التكلفة')
                        ->hiddenLabel()
                        ->numeric()
                        ->minValue(0)
                        ->step(0.000001)
                        ->default(fn (Get $get): mixed => static::isLyd($get('currency_id')) ? 1 : null)
                        ->disabled(fn (string $operation, Get $get, mixed $record): bool => static::costPriceIsLocked($operation, $get, $record))
                        ->dehydrated(fn (string $operation, Get $get, mixed $record): bool => $operation !== 'view' && ! static::costPriceIsLocked($operation, $get, $record))
                        ->required(fn (string $operation, Get $get, mixed $record): bool => $operation !== 'view'
                            && ! static::costPriceIsLocked($operation, $get, $record)
                            && ! static::isLyd($get('currency_id'))),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('اسم الحساب')->searchable(),
                TextColumn::make('bankBranch.bank.name')->label('المصرف')->searchable(),
                TextColumn::make('bankBranch.name')->label('الفرع')->searchable(),
                TextColumn::make('account_number')->label('رقم الحساب')->searchable(),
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

    protected static function isLyd(mixed $currencyId): bool
    {
        if (blank($currencyId)) {
            return false;
        }

        return Currency::query()->whereKey($currencyId)->where('code', 'LYD')->exists();
    }

    protected static function costPriceIsLocked(string $operation, Get $get, mixed $record): bool
    {
        if ($operation === 'view' || ! static::canAdjustCarriedBalance() || static::isLyd($get('currency_id'))) {
            return true;
        }

        $balanceId = $record instanceof AtmBankAccountBalance ? $record->getKey() : $get('id');

        if (blank($balanceId)) {
            return false;
        }

        $stored = AtmBankAccountBalance::query()->whereKey($balanceId)->first(['opening_balance']);

        if (! $stored instanceof AtmBankAccountBalance) {
            return false;
        }

        return round((float) $get('opening_balance'), 3) === round((float) $stored->opening_balance, 3);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAtmBankAccounts::route('/'),
            'create' => CreateAtmBankAccount::route('/create'),
            'view' => ViewAtmBankAccount::route('/{record}'),
            'edit' => EditAtmBankAccount::route('/{record}/edit'),
        ];
    }
}
