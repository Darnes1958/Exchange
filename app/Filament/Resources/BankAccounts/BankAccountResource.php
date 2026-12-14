<?php

namespace App\Filament\Resources\BankAccounts;

use App\Enums\BankAccountType;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\BankAccounts\Pages\CreateBankAccount;
use App\Filament\Resources\BankAccounts\Pages\EditBankAccount;
use App\Filament\Resources\BankAccounts\Pages\ListBankAccounts;
use App\Filament\Resources\BankAccounts\Pages\ViewBankAccount;
use App\Models\BankAccount;
use App\Models\Currency;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use App\Support\OpeningPhase;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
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

class BankAccountResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = BankAccount::class;

    protected static ?string $navigationLabel = 'الحسابات المصرفية';

    protected static ?string $modelLabel = 'حساب مصرفي';

    protected static ?string $pluralModelLabel = 'الحسابات المصرفية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static string|\UnitEnum|null $navigationGroup = 'المصارف';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('type', BankAccountType::Local->value)
            ->with('bankBranch.bank');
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
                ->afterStateHydrated(function (Set $set, ?BankAccount $record): void {
                    if ($record?->bankBranch instanceof LocalBankBranch) {
                        $set('local_bank_id', $record->bankBranch->local_bank_id);
                    }
                })
                ->afterStateUpdated(fn (Set $set) => $set('local_bank_branch_id', null))
                ->helperText('يُنشأ المصرف أولاً، ثم تُضاف فروعه من شاشة التعديل.'),
            Select::make('local_bank_branch_id')
                ->label('الفرع')
                ->options(function (Get $get, ?BankAccount $record): array {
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
                ->native(false)
                ->helperText('فروع المصرف المختار فقط.'),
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
                ->helperText('الحساب يتبع فرع المصرف. الرصيد الحالي ناتج الرصيد المنقول والحركات، ولا يُعدَّل يدوياً. الرصيد المنقول يُعدَّل في مرحلة الرصيد الإفتتاحي فقط، ثم يُقفل على الجميع. العملات: الدينار الليبي والدولار الأمريكي.')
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
                            ->whereIn('code', ['LYD', 'USD'])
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
                TextColumn::make('name')->label('اسم الحساب')->searchable(),
                TextColumn::make('bankBranch.bank.name')->label('المصرف')->searchable(),
                TextColumn::make('bankBranch.name')->label('الفرع')->searchable(),
                TextColumn::make('account_number')->label('رقم الحساب')->searchable(),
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
        return OpeningPhase::canEditOpeningBalances();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankAccounts::route('/'),
            'create' => CreateBankAccount::route('/create'),
            'view' => ViewBankAccount::route('/{record}'),
            'edit' => EditBankAccount::route('/{record}/edit'),
        ];
    }
}
