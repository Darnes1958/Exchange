<?php

namespace App\Filament\Resources\BankTransfers;

use App\Enums\BankAccountType;
use App\Enums\BankTransferMethod;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\BankTransfers\Pages\CreateBankTransfer;
use App\Filament\Resources\BankTransfers\Pages\ListBankTransfers;
use App\Filament\Resources\BankTransfers\Pages\ViewBankTransfer;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankTransfer;
use App\Models\Currency;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BankTransferResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = BankTransfer::class;

    protected static ?string $navigationLabel = 'تحويل بين الحسابات';

    protected static ?string $modelLabel = 'تحويل مصرفي';

    protected static ?string $pluralModelLabel = 'التحويل بين الحسابات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|\UnitEnum|null $navigationGroup = 'المصارف';

    protected static ?int $navigationSort = 5;

    public static function canCreate(): bool
    {
        return ! OpeningPhase::active() && ! WorkDayGate::blocksOperations() && parent::canCreate();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'dailyMovement',
            'currency',
            'fromAccount.bankBranch.bank',
            'toAccount.bankBranch.bank',
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('from_bank_account_id')
                ->label('من حساب')
                ->options(fn (?BankTransfer $record): array => static::accountOptions($record?->from_bank_account_id))
                ->searchable()
                ->preload()
                ->required()
                ->live()
                ->native(false),
            Select::make('to_bank_account_id')
                ->label('إلى حساب')
                ->options(function (Get $get, ?BankTransfer $record): array {
                    $options = static::accountOptions($record?->to_bank_account_id);
                    $fromId = (int) ($get('from_bank_account_id') ?: 0);

                    if ($fromId !== 0 && $fromId !== (int) $record?->to_bank_account_id) {
                        unset($options[$fromId]);
                    }

                    return $options;
                })
                ->searchable()
                ->preload()
                ->required()
                ->native(false),
            Select::make('currency_id')
                ->label('العملة')
                ->allowHtml()
                ->options(fn (): array => Currency::query()
                    ->where('is_active', true)
                    ->whereIn('code', ['LYD', 'USD'])
                    ->orderBy('id')
                    ->get()
                    ->mapWithKeys(fn (Currency $currency): array => [
                        $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
                    ])
                    ->all())
                ->searchable()
                ->required()
                ->live()
                ->native(false),
            Placeholder::make('available_balance')
                ->label('الرصيد المتاح')
                ->content(function (Get $get): string {
                    if (blank($get('from_bank_account_id')) || blank($get('currency_id'))) {
                        return '—';
                    }

                    $balance = BankAccountBalance::query()
                        ->where('bank_account_id', $get('from_bank_account_id'))
                        ->where('currency_id', $get('currency_id'))
                        ->value('current_balance');

                    return Numbers::format($balance ?? 0, 3);
                }),
            DatePicker::make('transfer_date')
                ->label('التاريخ')
                ->default(now())
                ->required()
                ->native(false),
            TextInput::make('amount')
                ->label('المبلغ')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->extraInputAttributes(['data-number-decimals' => '3']),
            Radio::make('method')
                ->label('طريقة التحويل')
                ->options(BankTransferMethod::options())
                ->default(BankTransferMethod::Electronic->value)
                ->inline()
                ->live()
                ->required(),
            TextInput::make('check_number')
                ->label('رقم الصك')
                ->maxLength(50)
                ->visible(fn (Get $get): bool => (string) $get('method') === BankTransferMethod::Check->value)
                ->helperText('اختياري، ولا يتكرر لهذا الحساب.'),
            TextInput::make('notes')
                ->label('ملاحظات')
                ->maxLength(255)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('dailyMovement.serial')->label('الحركة')->placeholder('—')->searchable(),
                TextColumn::make('transfer_date')->label('التاريخ')->date('Y-m-d'),
                TextColumn::make('fromAccount.account_number')
                    ->label('من حساب')
                    ->formatStateUsing(fn (mixed $state, BankTransfer $record): string => $record->fromAccount?->label() ?? (string) $state),
                TextColumn::make('toAccount.account_number')
                    ->label('إلى حساب')
                    ->formatStateUsing(fn (mixed $state, BankTransfer $record): string => $record->toAccount?->label() ?? (string) $state),
                TextColumn::make('currency.code')
                    ->label('العملة')
                    ->html()
                    ->formatStateUsing(fn (mixed $state): string => Currency::flagMarkup((string) $state)),
                TextColumn::make('amount')
                    ->label('المبلغ')
                    ->formatStateUsing(fn (mixed $state): string => Numbers::format($state, 3)),
                TextColumn::make('method')
                    ->label('الطريقة')
                    ->formatStateUsing(fn (BankTransferMethod|string|null $state): string => $state instanceof BankTransferMethod ? $state->label() : (string) $state),
                TextColumn::make('check_number')->label('رقم الصك')->placeholder('—'),
                TextColumn::make('user_name')->label('بواسطة'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    /**
     * @return array<int, string>
     */
    public static function accountOptions(?int $includeId = null): array
    {
        return BankAccount::query()
            ->where('type', BankAccountType::Local->value)
            ->where(function (Builder $query) use ($includeId): void {
                $query->where('is_active', true);

                if ($includeId) {
                    $query->orWhereKey($includeId);
                }
            })
            ->with('bankBranch.bank')
            ->orderBy('account_number')
            ->get()
            ->mapWithKeys(fn (BankAccount $account): array => [$account->id => $account->label()])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankTransfers::route('/'),
            'create' => CreateBankTransfer::route('/create'),
            'view' => ViewBankTransfer::route('/{record}'),
        ];
    }
}
