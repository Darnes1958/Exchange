<?php

namespace App\Filament\Resources\BankOperations;

use App\Enums\BankAccountType;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\BankOperations\Pages\CreateBankOperation;
use App\Filament\Resources\BankOperations\Pages\ListBankOperations;
use App\Filament\Resources\BankOperations\Pages\ViewBankOperation;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankOperation;
use App\Models\BankOperationType;
use App\Models\Currency;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BankOperationResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = BankOperation::class;

    protected static ?string $navigationLabel = 'العمليات المصرفية';

    protected static ?string $modelLabel = 'عملية مصرفية';

    protected static ?string $pluralModelLabel = 'العمليات المصرفية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'المصارف';

    protected static ?int $navigationSort = 7;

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
            'type',
            'account.bankBranch.bank',
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('bank_account_id')
                ->label('الحساب')
                ->options(fn (?BankOperation $record): array => static::accountOptions($record?->bank_account_id))
                ->searchable()
                ->preload()
                ->required()
                ->live()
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
                    if (blank($get('bank_account_id')) || blank($get('currency_id'))) {
                        return '—';
                    }

                    $balance = BankAccountBalance::query()
                        ->where('bank_account_id', $get('bank_account_id'))
                        ->where('currency_id', $get('currency_id'))
                        ->value('current_balance');

                    return Numbers::format($balance ?? 0, 3);
                }),
            DatePicker::make('operation_date')
                ->label('التاريخ')
                ->default(now())
                ->required()
                ->native(false),
            Select::make('bank_operation_type_id')
                ->label('نوع العملية')
                ->options(fn (?BankOperation $record): array => static::typeOptions($record?->bank_operation_type_id))
                ->searchable()
                ->preload()
                ->required()
                ->native(false),
            TextInput::make('amount')
                ->label('القيمة')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->extraInputAttributes(['data-number-decimals' => '3']),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('dailyMovement.serial')->label('الحركة')->placeholder('—')->searchable(),
                TextColumn::make('operation_date')->label('التاريخ')->date('Y-m-d'),
                TextColumn::make('account.account_number')
                    ->label('الحساب')
                    ->formatStateUsing(fn (mixed $state, BankOperation $record): string => $record->account?->label() ?? (string) $state),
                TextColumn::make('type.name')->label('نوع العملية')->searchable(),
                TextColumn::make('currency.code')
                    ->label('العملة')
                    ->html()
                    ->formatStateUsing(fn (mixed $state): string => Currency::flagMarkup((string) $state)),
                TextColumn::make('amount')
                    ->label('القيمة')
                    ->formatStateUsing(fn (mixed $state): string => Numbers::format($state, 3)),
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

    /**
     * @return array<int, string>
     */
    public static function typeOptions(?int $includeId = null): array
    {
        return BankOperationType::query()
            ->where(function (Builder $query) use ($includeId): void {
                $query->where('is_active', true);

                if ($includeId) {
                    $query->orWhereKey($includeId);
                }
            })
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (BankOperationType $type): array => [$type->id => $type->optionLabel()])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankOperations::route('/'),
            'create' => CreateBankOperation::route('/create'),
            'view' => ViewBankOperation::route('/{record}'),
        ];
    }
}
