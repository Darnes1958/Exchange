<?php

namespace App\Filament\Resources\ExchangeDeals;

use App\Enums\DailyMovementKind;
use App\Enums\DealPayment;
use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Filament\Concerns\CashierTopLevelNavigation;
use App\Filament\Forms\LocalBankAccountSelect;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\ExchangeDeals\Pages\CreateExchangeDeal;
use App\Filament\Resources\ExchangeDeals\Pages\EditExchangeDeal;
use App\Filament\Resources\ExchangeDeals\Pages\ListExchangeDeals;
use App\Filament\Resources\ExchangeDeals\Pages\ViewExchangeDeal;
use App\Filament\Resources\ExchangeDeals\RelationManagers\ExchangeDealLogsRelationManager;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\CustodyHandover;
use App\Models\Customer;
use App\Models\DailyMovement;
use App\Models\ExchangeDeal;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkDay;
use App\Services\ExchangeTradeService;
use App\Support\CashierScreen;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ExchangeDealResource extends Resource
{
    use CashierTopLevelNavigation;

    protected static ?string $model = ExchangeDeal::class;

    protected static ?string $navigationLabel = 'البيع والشراء';

    protected static ?string $modelLabel = 'عملية';

    protected static ?string $pluralModelLabel = 'البيع والشراء';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'التقارير';

    protected static ?int $navigationSort = 2;

    protected static ?int $cashierNavigationSort = 1;

    public static function canCreate(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->role === UserRole::Cashier
            && ! OpeningPhase::active()
            && ! WorkDayGate::blocksOperations();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canRevise(ExchangeDeal $deal): bool
    {
        return false;
    }

    public static function canCancel(ExchangeDeal $deal): bool
    {
        $user = Auth::user();
        $day = WorkDay::current();

        return $user instanceof User
            && $user->role === UserRole::Cashier
            && ! WorkDayGate::blocksOperations()
            && $deal->status !== DealStatus::Cancelled
            && $day instanceof WorkDay
            && (int) $day->id === (int) $deal->work_day_id
            && (int) CashierVault::query()->where('user_id', $user->id)->where('is_active', true)->value('id') === (int) $deal->cashier_vault_id;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $day = WorkDay::current();

        $query->with('dailyMovement');

        if (! $day instanceof WorkDay) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where('work_day_id', $day->id);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('إلغاء')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('إلغاء المعاملة')
            ->modalDescription('يُعكس أثر المعاملة ويُحفظ رقم حركة الإلغاء. لا تُغلق النافذة قبل كتابة الرقم.')
            ->visible(fn (ExchangeDeal $record): bool => static::canCancel($record))
            ->action(function (ExchangeDeal $record): void {
                $user = Auth::user();

                try {
                    ExchangeTradeService::cancelSale($record, $user instanceof User ? $user : null);
                    Notification::make()->title('أُلغيت المعاملة')->success()->send();
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->danger()
                        ->send();
                }
            });
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.deal-summary')
                ->viewData(fn (Get $get): array => [
                    'rate' => Numbers::format($get('rate') ?? 0, 3),
                    'total' => Numbers::format(static::lydPreview($get), 3),
                ])
                ->columnSpanFull(),
            Flex::make([
                Radio::make('type')
                    ->label('النوع')
                    ->options(TradeSide::options())
                    ->default(TradeSide::Sell->value)
                    ->inline()
                    ->live()
                    ->required()
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->afterStateUpdated(function (Get $get, Set $set): void {
                        if ((string) $get('type') !== TradeSide::Sell->value) {
                            $set('local_bank_id', null);
                            $set('local_bank_branch_id', null);
                            $set('bank_account_id', null);
                        } elseif (! in_array((int) $get('currency_id'), static::cashierHeldCurrencyIds(), true)) {
                            $set('currency_id', static::defaultSellCurrencyId());
                        }

                        static::fillRate($get, $set);
                    }),
                Radio::make('payment')
                    ->label('الدفع')
                    ->options(DealPayment::options())
                    ->default(DealPayment::Cash->value)
                    ->inline()
                    ->live()
                    ->required()
                    ->afterStateUpdated(function (Get $get, Set $set): void {
                        if ((string) $get('payment') !== DealPayment::Check->value) {
                            $set('local_bank_id', null);
                            $set('local_bank_branch_id', null);
                            $set('bank_account_id', null);
                        }

                        static::fillRate($get, $set);
                    }),
            ])->columnSpanFull(),
            Grid::make(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('customer_id')
                        ->label('الزبون')
                        ->relationship('customer', 'name', fn (Builder $query): Builder => $query->orderBy('name'))
                        ->default(fn (): mixed => Customer::query()->where('is_general', true)->value('id') ?? 1)
                        ->searchable()
                        ->preload()
                        ->live()
                        ->required()
                        ->manageOptionForm(fn (): array => CustomerResource::formFields())
                        ->createOptionAction(fn (Action $action): Action => $action
                            ->label('زبون جديد')
                            ->modalHeading('زبون جديد')
                            ->modalSubmitActionLabel('حفظ'))
                        ->editOptionAction(fn (Action $action): Action => $action
                            ->label('تعديل الزبون')
                            ->modalHeading('تعديل الزبون')
                            ->modalSubmitActionLabel('حفظ')),
                    ...LocalBankAccountSelect::make(
                        'bank_account_id',
                        fn (Get $get): bool => (string) $get('type') === TradeSide::Sell->value && (string) $get('payment') === DealPayment::Check->value,
                        fn (Select $select): Select => $select
                            ->disabled(fn (string $operation): bool => $operation === 'view')
                            ->afterStateUpdatedJs(<<<'JS'
                                setTimeout(() => {
                                    const quantity = document.querySelector('[data-initial-focus]');
                                    if (! (quantity instanceof HTMLElement) || quantity.disabled) {
                                        return;
                                    }
                                    quantity.focus();
                                    if (typeof quantity.select === 'function') {
                                        quantity.select();
                                    }
                                }, 50);
                            JS),
                    ),
                ]),
            Grid::make(3)
                ->columnSpanFull()
                ->schema([
                    Select::make('currency_id')
                        ->label('العملة')
                        ->hiddenLabel()
                        ->prefix('العملة')
                        ->allowHtml()
                        ->options(fn (Get $get, ?ExchangeDeal $record): array => static::currencyOptions(
                            (string) $get('type'),
                            $record instanceof ExchangeDeal ? (int) $record->currency_id : null,
                        ))
                        ->searchable()
                        ->live()
                        ->default(fn (): mixed => static::defaultSellCurrencyId())
                        ->required()
                        ->extraAttributes(['data-focus-quantity' => '1'])
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            static::fillRate($get, $set);
                        })
                        ->afterStateUpdatedJs(<<<'JS'
                            if (typeof requestQuantityFocus === 'function') {
                                requestQuantityFocus();
                            }
                        JS),
                    TextInput::make('quantity')
                        ->label('الكمية')
                        ->hiddenLabel()
                        ->prefix('الكمية')
                        ->numeric()
                        ->minValue(0.001)
                        ->step(0.001)
                        ->live()
                        ->required()
                        ->autofocus()
                        ->extraInputAttributes(['data-initial-focus' => '1', 'data-number-decimals' => '3']),
                    TextInput::make('rate')
                        ->label('السعر')
                        ->hiddenLabel()
                        ->prefix('السعر')
                        ->numeric()
                        ->minValue(0.001)
                        ->step(0.001)
                        ->live()
                        ->required()
                        ->default(function (): mixed {
                            $currency = Currency::query()->find(static::defaultSellCurrencyId());

                            return $currency instanceof Currency
                                ? Numbers::format($currency->sell_cash_rate, 3)
                                : null;
                        })
                        ->extraInputAttributes(['data-number-decimals' => '3']),
                ]),
            TextInput::make('paid_amount')
                ->label('المدفوع')
                ->numeric()
                ->default(0)
                ->minValue(0)
                ->step(0.001)
                ->live()
                ->visible(fn (Get $get): bool => ! static::customerIsGeneral($get('customer_id')))
                ->dehydrated(fn (Get $get): bool => ! static::customerIsGeneral($get('customer_id')))
                ->required(fn (Get $get): bool => ! static::customerIsGeneral($get('customer_id')))
                ->rule(function (Get $get): \Closure {
                    return function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                        if ((float) $value > static::lydPreview($get)) {
                            $fail('المدفوع لا يتجاوز قيمة المباع.');
                        }
                    };
                })
                ->helperText('يمكن أن يكون صفراً، ولا يتجاوز القيمة الإجمالية بالدينار. البيع يُصدر إيصال قبض والشراء إيصال دفع بالقيمة المدفوعة، ويُرصد الباقي على رصيد الزبون بالدينار.')
                ->extraInputAttributes(['data-number-decimals' => '3'])
                ->columnSpanFull(),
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
                TextColumn::make('id')->label('الرقم'),
                TextColumn::make('created_at')->label('الوقت')->dateTime('Y-m-d H:i'),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->formatStateUsing(fn (DealStatus|string|null $state): string => $state instanceof DealStatus ? $state->label() : (string) $state)
                    ->color(fn (DealStatus|string|null $state): ?string => ($state === DealStatus::Cancelled || $state === DealStatus::Cancelled->value) ? 'danger' : null),
                TextColumn::make('type')
                    ->label('النوع')
                    ->formatStateUsing(fn (TradeSide|string|null $state): string => $state instanceof TradeSide ? $state->label() : (string) $state)
                    ->color(fn (TradeSide|string|null $state): string => match (true) {
                        $state === TradeSide::Sell || $state === TradeSide::Sell->value => 'success',
                        $state === TradeSide::Buy || $state === TradeSide::Buy->value => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('payment')
                    ->label('الدفع')
                    ->formatStateUsing(fn (DealPayment|string|null $state): string => $state instanceof DealPayment ? $state->label() : (string) $state),
                TextColumn::make('customer.name')->label('الزبون'),
                TextColumn::make('bankAccount.account_number')
                    ->label('الحساب')
                    ->placeholder('—')
                    ->formatStateUsing(fn (?string $state, ExchangeDeal $record): string => $record->bankAccount?->label() ?? '—'),
                TextColumn::make('currency.code')->label('العملة'),
                TextColumn::make('quantity')->label('الكمية')->numeric(decimalPlaces: 3),
                TextColumn::make('rate')->label('السعر')->numeric(decimalPlaces: 3),
                TextColumn::make('lyd_amount')
                    ->label('الدينار')
                    ->numeric(decimalPlaces: 3)
                    ->summarize(static::dayTotal(3)),
                TextColumn::make('paid_amount')
                    ->label('المدفوع')
                    ->numeric(decimalPlaces: 3)
                    ->placeholder('—'),
                TextColumn::make('cost_price')
                    ->label('التكلفة')
                    ->numeric(decimalPlaces: 3)
                    ->visible(fn (): bool => ! CashierScreen::isCashier()),
                TextColumn::make('profit')
                    ->label('الربح')
                    ->numeric(decimalPlaces: 3)
                    ->summarize(static::dayTotal(3))
                    ->visible(fn (): bool => ! CashierScreen::isCashier()),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
                static::cancelAction(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ExchangeDealLogsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExchangeDeals::route('/'),
            'create' => CreateExchangeDeal::route('/create'),
            'view' => ViewExchangeDeal::route('/{record}'),
            'edit' => EditExchangeDeal::route('/{record}/edit'),
        ];
    }

    private static function dayTotal(int $decimals): Sum
    {
        return Sum::make()
            ->hiddenLabel()
            ->numeric(decimalPlaces: $decimals)
            ->query(fn ($query) => $query->where('status', '!=', DealStatus::Cancelled->value));
    }

    public static function fillRate(Get $get, Set $set): void
    {
        $currency = Currency::query()->find($get('currency_id'));

        if (! $currency instanceof Currency) {
            return;
        }

        $side = TradeSide::tryFrom((string) $get('type')) ?? TradeSide::Sell;
        $payment = DealPayment::tryFrom((string) $get('payment')) ?? DealPayment::Cash;
        $set('rate', Numbers::format($currency->{match (true) {
            $side === TradeSide::Buy && $payment === DealPayment::Check => 'buy_check_rate',
            $side === TradeSide::Buy => 'buy_cash_rate',
            $payment === DealPayment::Check => 'sell_check_rate',
            default => 'sell_cash_rate',
        }}, 3));
    }

    public static function customerIsGeneral(mixed $customerId): bool
    {
        if (blank($customerId)) {
            return true;
        }

        return (bool) Customer::query()->whereKey($customerId)->value('is_general');
    }

    public static function lydPreview(Get $get): float
    {
        return round(static::numericValue($get('quantity')) * static::numericValue($get('rate')), 3);
    }

    /**
     * @return array<int, string>
     */
    public static function currencyOptions(?string $type, ?int $includeCurrencyId = null): array
    {
        $query = Currency::query()
            ->where('is_active', true)
            ->where('code', '!=', 'LYD')
            ->orderBy('id');

        if ($type !== TradeSide::Buy->value) {
            $ids = static::cashierHeldCurrencyIds();

            if ($includeCurrencyId) {
                $ids[] = $includeCurrencyId;
            }

            if ($ids === []) {
                return [];
            }

            $query->whereIn('id', array_values(array_unique($ids)));
        }

        return $query
            ->get()
            ->mapWithKeys(fn (Currency $currency): array => [
                $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
            ])
            ->all();
    }

    public static function defaultSellCurrencyId(): ?int
    {
        $ids = static::cashierHeldCurrencyIds();

        if ($ids === []) {
            return null;
        }

        $usd = Currency::query()->where('code', 'USD')->whereIn('id', $ids)->value('id');

        if ($usd) {
            return (int) $usd;
        }

        $first = Currency::query()->whereIn('id', $ids)->orderBy('id')->value('id');

        return $first ? (int) $first : null;
    }

    /**
     * @return list<int>
     */
    private static function cashierHeldCurrencyIds(): array
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return [];
        }

        $vaultId = CashierVault::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->value('id');

        if (! $vaultId) {
            return [];
        }

        return CashierVaultBalance::query()
            ->where('cashier_vault_id', $vaultId)
            ->where('current_balance', '>', 0)
            ->pluck('currency_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public static function cashierJournalQuery(): Builder
    {
        $query = DailyMovement::query()->with([
            'movable' => function (MorphTo $morphTo): void {
                $morphTo->morphWith([
                    ExchangeDeal::class => ['currency', 'customer', 'bankAccount.bankBranch.bank'],
                    CustodyHandover::class => ['lines.currency'],
                    Voucher::class => ['currency', 'customer'],
                ]);
            },
        ]);

        $day = WorkDay::current();
        $user = Auth::user();
        $vaultId = $user instanceof User
            ? CashierVault::query()->where('user_id', $user->id)->where('is_active', true)->value('id')
            : null;

        if (! $day instanceof WorkDay) {
            return $query->whereRaw('0 = 1');
        }

        return $query
            ->where('work_day_id', $day->id)
            ->where(function (Builder $query) use ($vaultId): void {
                $query->where('kind', DailyMovementKind::ExchangeDeal->value);

                if ($vaultId) {
                    $query->orWhere(function (Builder $query) use ($vaultId): void {
                        $query->where('cashier_vault_id', $vaultId)
                            ->whereIn('kind', [
                                DailyMovementKind::CustodyIssue->value,
                                DailyMovementKind::CustodyReturn->value,
                                DailyMovementKind::VoucherReceipt->value,
                                DailyMovementKind::VoucherPayment->value,
                            ]);
                    });
                }
            });
    }

    public static function cashierJournalTable(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => static::cashierJournalQuery())
            ->columns([
                TextColumn::make('serial')->label('الحركة')->searchable(),
                TextColumn::make('movable_id')->label('الرقم'),
                TextColumn::make('created_at')->label('الوقت')->dateTime('Y-m-d H:i'),
                TextColumn::make('deal_status')
                    ->label('الحالة')
                    ->state(fn (DailyMovement $record): string => static::movementDeal($record)?->status->label() ?? '—')
                    ->color(fn (DailyMovement $record): ?string => static::movementDeal($record)?->status === DealStatus::Cancelled ? 'danger' : null),
                TextColumn::make('movement_type')
                    ->label('النوع')
                    ->state(fn (DailyMovement $record): string => static::movementTypeLabel($record))
                    ->color(fn (DailyMovement $record): string => static::movementTypeColor($record)),
                TextColumn::make('deal_payment')
                    ->label('الدفع')
                    ->state(fn (DailyMovement $record): string => static::movementDeal($record)?->payment->label() ?? '—'),
                TextColumn::make('deal_customer')
                    ->label('الزبون')
                    ->state(fn (DailyMovement $record): string => static::movementDeal($record)?->customer?->name
                        ?? static::movementVoucher($record)?->customer?->name
                        ?? '—'),
                TextColumn::make('deal_account')
                    ->label('الحساب')
                    ->state(fn (DailyMovement $record): string => static::movementDeal($record)?->bankAccount?->label() ?: '—'),
                TextColumn::make('currency_flag')
                    ->label('العملة')
                    ->html()
                    ->state(fn (DailyMovement $record): string => $record->currencyFlagHtml()),
                TextColumn::make('deal_quantity')
                    ->label('الكمية')
                    ->state(fn (DailyMovement $record): string => static::movementQuantity($record)),
                TextColumn::make('deal_rate')
                    ->label('السعر')
                    ->state(fn (DailyMovement $record): string => static::movementMoney(
                        static::movementDeal($record)?->rate ?? static::movementVoucher($record)?->rate,
                        3,
                    )),
                TextColumn::make('deal_lyd')
                    ->label('الدينار')
                    ->state(fn (DailyMovement $record): string => static::movementMoney(
                        static::movementDeal($record)?->lyd_amount ?? static::custodyLyd($record) ?? static::movementVoucher($record)?->lyd_amount,
                        3,
                    )),
                TextColumn::make('deal_paid')
                    ->label('المدفوع')
                    ->state(fn (DailyMovement $record): string => static::movementMoney(static::movementDeal($record)?->paid_amount, 3)),
                TextColumn::make('deal_cost')
                    ->label('التكلفة')
                    ->visible(fn (): bool => ! CashierScreen::isCashier())
                    ->state(fn (DailyMovement $record): string => static::movementMoney(static::movementDeal($record)?->cost_price, 3)),
                TextColumn::make('deal_profit')
                    ->label('الربح')
                    ->visible(fn (): bool => ! CashierScreen::isCashier())
                    ->state(fn (DailyMovement $record): string => static::movementMoney(static::movementDeal($record)?->profit, 3)),
            ])
            ->description(function (): string {
                $total = 'إجمالي الدينار '.static::openDayDealTotal('lyd_amount');

                return CashierScreen::isCashier()
                    ? $total
                    : $total.' — إجمالي الربح '.static::openDayDealTotal('profit');
            })
            ->defaultSort('id', 'desc')
            ->recordUrl(function (DailyMovement $record): ?string {
                $deal = static::movementDeal($record);

                if (! $deal instanceof ExchangeDeal || ! static::canView($deal)) {
                    return null;
                }

                return static::getUrl('view', ['record' => $deal]);
            })
            ->recordActions([
                Action::make('viewDeal')
                    ->label('عرض')
                    ->icon('heroicon-o-eye')
                    ->url(fn (DailyMovement $record): ?string => ($deal = static::movementDeal($record)) instanceof ExchangeDeal
                        ? static::getUrl('view', ['record' => $deal])
                        : null)
                    ->visible(fn (DailyMovement $record): bool => static::movementDeal($record) instanceof ExchangeDeal),
                static::journalCancelAction(),
            ]);
    }

    public static function movementDeal(DailyMovement $movement): ?ExchangeDeal
    {
        return $movement->movable instanceof ExchangeDeal ? $movement->movable : null;
    }

    public static function movementVoucher(DailyMovement $movement): ?Voucher
    {
        return $movement->movable instanceof Voucher ? $movement->movable : null;
    }

    public static function movementTypeLabel(DailyMovement $movement): string
    {
        $deal = static::movementDeal($movement);

        if ($deal instanceof ExchangeDeal && $movement->kind === DailyMovementKind::ExchangeDeal) {
            return $deal->type->label();
        }

        if ($movement->kind === DailyMovementKind::ExchangeDealCancel) {
            return 'إلغاء '.($deal?->type->label() ?? 'صرف');
        }

        return $movement->kind instanceof DailyMovementKind ? $movement->kind->label() : (string) $movement->kind;
    }

    public static function movementTypeColor(DailyMovement $movement): string
    {
        $deal = static::movementDeal($movement);

        if ($deal instanceof ExchangeDeal && $movement->kind === DailyMovementKind::ExchangeDeal) {
            return $deal->type === TradeSide::Sell ? 'success' : 'danger';
        }

        if ($movement->kind === DailyMovementKind::CustodyIssue || $movement->kind === DailyMovementKind::VoucherReceipt) {
            return 'info';
        }

        if ($movement->kind === DailyMovementKind::VoucherPayment) {
            return 'danger';
        }

        if ($movement->kind === DailyMovementKind::CustodyReturn || $movement->kind === DailyMovementKind::ExchangeDealCancel) {
            return 'warning';
        }

        return 'gray';
    }

    private static function journalCancelAction(): Action
    {
        return Action::make('cancelDeal')
            ->label('إلغاء')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('إلغاء المعاملة')
            ->modalDescription('يُعكس أثر المعاملة ويُحفظ رقم حركة الإلغاء.')
            ->visible(fn (DailyMovement $record): bool => ($deal = static::movementDeal($record)) instanceof ExchangeDeal && static::canCancel($deal))
            ->action(function (DailyMovement $record): void {
                $deal = static::movementDeal($record);
                $user = Auth::user();

                if (! $deal instanceof ExchangeDeal) {
                    return;
                }

                try {
                    ExchangeTradeService::cancelSale($deal, $user instanceof User ? $user : null);
                    Notification::make()->title('أُلغيت المعاملة')->success()->send();
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title(collect($exception->errors())->flatten()->first())
                        ->danger()
                        ->send();
                }
            });
    }

    private static function movementQuantity(DailyMovement $movement): string
    {
        $deal = static::movementDeal($movement);

        if ($deal instanceof ExchangeDeal) {
            return number_format((float) $deal->quantity, 3, '.', ',');
        }

        $voucher = static::movementVoucher($movement);

        if ($voucher instanceof Voucher) {
            return number_format((float) $voucher->amount, 3, '.', ',');
        }

        $handover = $movement->movable;

        if (! $handover instanceof CustodyHandover) {
            return '—';
        }

        $summary = $handover->lines
            ->map(fn ($line): string => trim(($line->currency?->code ?? '').' '.number_format((float) $line->amount, 3, '.', ',')))
            ->filter()
            ->implode('، ');

        return $summary !== '' ? $summary : '—';
    }

    private static function custodyLyd(DailyMovement $movement): mixed
    {
        $handover = $movement->movable;

        if (! $handover instanceof CustodyHandover) {
            return null;
        }

        $line = $handover->lines->first(fn ($line): bool => strtoupper((string) ($line->currency?->code ?? '')) === 'LYD');

        return $line?->amount;
    }

    private static function movementMoney(mixed $value, int $decimals): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return number_format((float) $value, $decimals, '.', ',');
    }

    private static function openDayDealTotal(string $column): string
    {
        $day = WorkDay::current();

        if (! $day instanceof WorkDay) {
            return '0.000';
        }

        $sum = ExchangeDeal::query()
            ->where('work_day_id', $day->id)
            ->where('status', '!=', DealStatus::Cancelled->value)
            ->sum($column);

        return number_format((float) $sum, 3, '.', ',');
    }

    private static function numericValue(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace([',', ' '], '', $value);
        }

        return (float) $value;
    }
}
