<?php

namespace App\Filament\Resources\VisaCards;

use App\Enums\UserRole;
use App\Enums\VisaCardSettlement;
use App\Enums\VisaCardStage;
use App\Filament\Concerns\CashierTopLevelNavigation;
use App\Filament\Forms\LocalBankAccountSelect;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\VisaCards\Pages\CreateVisaCard;
use App\Filament\Resources\VisaCards\Pages\ListVisaCards;
use App\Filament\Resources\VisaCards\Pages\ViewVisaCard;
use App\Filament\Resources\VisaCards\RelationManagers\VisaCardEventsRelationManager;
use App\Models\User;
use App\Models\VisaCard;
use App\Models\WorkDay;
use App\Services\VisaCardService;
use App\Support\CashierScreen;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class VisaCardResource extends Resource
{
    use CashierTopLevelNavigation;

    protected static ?string $model = VisaCard::class;

    protected static ?string $navigationLabel = 'بطاقات الفيزا';

    protected static ?string $modelLabel = 'بطاقة فيزا';

    protected static ?string $pluralModelLabel = 'بطاقات الفيزا';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|\UnitEnum|null $navigationGroup = 'البطاقات';

    protected static ?int $navigationSort = 3;

    protected static ?int $cashierNavigationSort = 4;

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

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canOperate(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->role === UserRole::Cashier
            && ! WorkDayGate::blocksOperations()
            && WorkDay::current() instanceof WorkDay;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('dailyMovement');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(VisaCardForm::components());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('dailyMovement.serial')->label('الحركة')->placeholder('—')->searchable(),
                TextColumn::make('code')->label('الكود')->searchable(),
                TextColumn::make('bank.name')->label('المصرف')->searchable(),
                TextColumn::make('branch.name')->label('الفرع')->searchable(),
                TextColumn::make('card_number')
                    ->label('البطاقة')
                    ->searchable()
                    ->formatStateUsing(fn (mixed $state, VisaCard $record): string => $record->maskedNumber()),
                TextColumn::make('holder_name')->label('صاحب البطاقة')->searchable(),
                TextColumn::make('supplier.name')->label('المورد')->searchable(),
                TextColumn::make('stage')
                    ->label('المرحلة')
                    ->formatStateUsing(fn (VisaCardStage|string|null $state): string => $state instanceof VisaCardStage
                        ? $state->label()
                        : (VisaCardStage::tryFrom((string) $state)?->label() ?? (string) $state))
                    ->color(fn (VisaCardStage|string|null $state): string => match (true) {
                        $state === VisaCardStage::Sold || $state === VisaCardStage::Sold->value => 'success',
                        $state === VisaCardStage::Cancelled || $state === VisaCardStage::Cancelled->value => 'danger',
                        $state === VisaCardStage::Withdrawn || $state === VisaCardStage::Withdrawn->value => 'info',
                        $state === VisaCardStage::Loaded || $state === VisaCardStage::Deposited
                            || $state === VisaCardStage::Loaded->value || $state === VisaCardStage::Deposited->value => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('usd_balance')->label('رصيد $')->numeric(decimalPlaces: 3),
                TextColumn::make('total_cost')
                    ->label('التكلفة')
                    ->numeric(decimalPlaces: 3)
                    ->visible(fn (): bool => ! CashierScreen::isCashier()),
                TextColumn::make('purchase_price')->label('الشراء')->numeric(decimalPlaces: 3),
                TextColumn::make('profit')
                    ->label('الربح')
                    ->numeric(decimalPlaces: 3)
                    ->visible(fn (): bool => ! CashierScreen::isCashier()),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                ViewAction::make(),
                static::cancelAction(),
                static::matchAction(),
                static::reserveAction(),
                static::depositAction(),
                static::sellAction(),
                static::withdrawAction(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            VisaCardEventsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVisaCards::route('/'),
            'create' => CreateVisaCard::route('/create'),
            'view' => ViewVisaCard::route('/{record}'),
        ];
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancelPurchase')
            ->label('إلغاء')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('إلغاء شراء البطاقة')
            ->modalDescription('يُعاد مبلغ الشراء إلى عهدة الصراف ويُحفظ رقم حركة الإلغاء. الإلغاء متاح قبل أي حركة لاحقة.')
            ->visible(fn (VisaCard $record): bool => static::canOperate()
                && $record->stage !== VisaCardStage::Cancelled
                && $record->events()->count() === 1)
            ->action(function (VisaCard $record): void {
                static::run(fn () => VisaCardService::cancel($record, Auth::user() instanceof User ? Auth::user() : null), 'أُلغيت البطاقة');
            });
    }

    public static function matchAction(): Action
    {
        return Action::make('match')
            ->label('مطابقة')
            ->color('gray')
            ->visible(fn (VisaCard $record): bool => static::canOperate() && $record->canMatch())
            ->schema(static::expenseFields(false))
            ->action(function (VisaCard $record, array $data): void {
                static::run(fn () => VisaCardService::match($record, $data, Auth::user() instanceof User ? Auth::user() : null), 'تمت المطابقة');
            });
    }

    public static function reserveAction(): Action
    {
        return Action::make('reserve')
            ->label('تم الحجز')
            ->color('warning')
            ->visible(fn (VisaCard $record): bool => static::canOperate() && $record->canReserve())
            ->schema(static::expenseFields(true))
            ->action(function (VisaCard $record, array $data): void {
                static::run(fn () => VisaCardService::reserve($record, $data, Auth::user() instanceof User ? Auth::user() : null), 'سُجّل الحجز');
            });
    }

    public static function depositAction(): Action
    {
        return Action::make('deposit')
            ->label('تم الإيداع')
            ->color('primary')
            ->visible(fn (VisaCard $record): bool => static::canOperate() && $record->canDeposit())
            ->schema([
                ...static::expenseFields(true),
                Radio::make('settlement')
                    ->label('طريقة الدفع')
                    ->options(VisaCardSettlement::options())
                    ->default(VisaCardSettlement::Cash->value)
                    ->inline()
                    ->live()
                    ->required(),
                ...LocalBankAccountSelect::make(
                    'bank_account_id',
                    fn (Get $get): bool => $get('settlement') === VisaCardSettlement::Bank->value,
                ),
                TextInput::make('usd_amount')
                    ->label('القيمة المعبأة بالدولار')
                    ->numeric()
                    ->minValue(0.001)
                    ->required()
                    ->extraInputAttributes(['data-number-decimals' => '3']),
            ])
            ->action(function (VisaCard $record, array $data): void {
                static::run(fn () => VisaCardService::deposit($record, $data, Auth::user() instanceof User ? Auth::user() : null), 'تم الإيداع');
            });
    }

    public static function sellAction(): Action
    {
        return Action::make('sell')
            ->label('بيع')
            ->color('success')
            ->visible(fn (VisaCard $record): bool => static::canOperate() && $record->canSell())
            ->schema([
                DatePicker::make('event_date')->label('التاريخ')->default(now())->required(),
                TextInput::make('sold_to')->label('بيعت إلى')->required()->maxLength(255),
                TextInput::make('sale_price')
                    ->label('سعر البيع')
                    ->numeric()
                    ->minValue(0.001)
                    ->required()
                    ->extraInputAttributes(['data-number-decimals' => '3']),
                Radio::make('settlement')
                    ->label('القبض')
                    ->options(VisaCardSettlement::options())
                    ->default(VisaCardSettlement::Cash->value)
                    ->inline()
                    ->live()
                    ->required(),
                ...LocalBankAccountSelect::make(
                    'bank_account_id',
                    fn (Get $get): bool => $get('settlement') === VisaCardSettlement::Bank->value,
                ),
                Placeholder::make('cost_hint')
                    ->label('التكلفة الحالية')
                    ->visible(fn (): bool => ! CashierScreen::isCashier())
                    ->content(fn (VisaCard $record): string => number_format((float) $record->total_cost, 3, '.', ',')),
            ])
            ->action(function (VisaCard $record, array $data): void {
                static::run(fn () => VisaCardService::sell($record, $data, Auth::user() instanceof User ? Auth::user() : null), 'بيعت البطاقة');
            });
    }

    public static function withdrawAction(): Action
    {
        return Action::make('withdraw')
            ->label('سحب')
            ->color('danger')
            ->visible(fn (VisaCard $record): bool => static::canOperate() && $record->canWithdraw())
            ->schema([
                DatePicker::make('event_date')->label('التاريخ')->default(now())->required(),
                Placeholder::make('usd_on_card')
                    ->label('رصيد البطاقة $')
                    ->content(fn (VisaCard $record): string => number_format((float) $record->usd_balance, 3, '.', ',')),
                TextInput::make('commission')
                    ->label('عمولة السحب')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->required()
                    ->live()
                    ->extraInputAttributes(['data-number-decimals' => '3']),
                Placeholder::make('net_hint')
                    ->label('صافي الدولار')
                    ->content(function (Get $get, VisaCard $record): string {
                        $commission = (float) str_replace(',', '', (string) $get('commission'));
                        $net = (float) $record->usd_balance - $commission;

                        return number_format($net, 3, '.', ',');
                    }),
            ])
            ->action(function (VisaCard $record, array $data): void {
                static::run(fn () => VisaCardService::withdraw($record, $data, Auth::user() instanceof User ? Auth::user() : null), 'سُحب رصيد البطاقة');
            });
    }

    /**
     * @return list<DatePicker|TextInput>
     */
    private static function expenseFields(bool $amountRequired): array
    {
        return [
            DatePicker::make('event_date')->label('التاريخ')->default(now())->required(),
            TextInput::make('lyd_amount')
                ->label('المبلغ')
                ->numeric()
                ->minValue($amountRequired ? 0.001 : 0)
                ->default($amountRequired ? null : 0)
                ->required()
                ->extraInputAttributes(['data-number-decimals' => '3']),
        ];
    }

    /**
     * @param  callable(): mixed  $callback
     */
    private static function run(callable $callback, string $title): void
    {
        try {
            $callback();
            Notification::make()->title($title)->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }
}
