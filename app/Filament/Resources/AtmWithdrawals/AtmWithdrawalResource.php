<?php

namespace App\Filament\Resources\AtmWithdrawals;

use App\Enums\AtmAssigneeType;
use App\Enums\AtmWithdrawalStatus;
use App\Enums\UserRole;
use App\Filament\Concerns\CashiersOnly;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\AtmWithdrawals\Pages\CreateAtmWithdrawal;
use App\Filament\Resources\AtmWithdrawals\Pages\ListAtmWithdrawals;
use App\Filament\Resources\AtmWithdrawals\Pages\ViewAtmWithdrawal;
use App\Models\AtmMachine;
use App\Models\AtmWithdrawal;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\ExternalOffice;
use App\Models\User;
use App\Services\AtmWithdrawalService;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AtmWithdrawalResource extends Resource
{
    use CashiersOnly;

    protected static ?string $model = AtmWithdrawal::class;

    protected static ?string $navigationLabel = 'سحوبات الماكينات';

    protected static ?string $modelLabel = 'سحب ماكينة';

    protected static ?string $pluralModelLabel = 'سحوبات الماكينات';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|\UnitEnum|null $navigationGroup = 'ماكينات سحب عملة';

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
        $query = parent::getEloquentQuery()->with([
            'dailyMovement',
            'machine',
            'bankAccount.bankBranch.bank',
            'externalOffice',
            'branch',
            'bankFee',
        ]);

        $user = Auth::user();

        if ($user instanceof User && $user->worksInBranch() && filled($user->operationalBranchId())) {
            $query->whereHas('machine', fn (Builder $machines): Builder => $machines->where('branch_id', $user->operationalBranchId()));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('atm_machine_id')
                ->label('الماكينة')
                ->options(function (): array {
                    $user = Auth::user();

                    return AtmMachine::optionsFor($user instanceof User ? $user : null);
                })
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(fn (mixed $state, Set $set) => static::applyMachineAssignee($state, $set))
                ->native(false)
                ->helperText('تظهر فقط ماكينات الفرع الذي يتبعه المستخدم.'),
            DatePicker::make('withdrawal_date')
                ->label('تاريخ السحب')
                ->default(now())
                ->native(false)
                ->required(),
            TextInput::make('lyd_amount')
                ->label('إجمالي المسحوب د.ل')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->live(onBlur: true)
                ->extraInputAttributes(['data-number-decimals' => '3']),
            TextInput::make('rate')
                ->label('السعر')
                ->numeric()
                ->minValue(0.000001)
                ->required()
                ->live(onBlur: true)
                ->extraInputAttributes(['data-number-decimals' => '6']),
            TextInput::make('our_fee_rate')
                ->label('عمولتنا %')
                ->numeric()
                ->minValue(0)
                ->required()
                ->live(onBlur: true)
                ->extraInputAttributes(['data-number-decimals' => '3']),
            Placeholder::make('bank_fee_rate_display')
                ->label('عمولة المصرف %')
                ->content(function (Get $get): string {
                    $user = Auth::user();
                    $machine = AtmMachine::findAccessible(
                        $user instanceof User ? $user : null,
                        $get('atm_machine_id'),
                    );

                    return $machine ? Numbers::format((float) $machine->bank_fee_rate, 3) : '—';
                }),
            Placeholder::make('usd_amount_preview')
                ->label('المعادل بالدولار')
                ->content(fn (Get $get): string => static::previewLabel($get, 'usd_amount')),
            Placeholder::make('net_payable_preview')
                ->label('صافي السحب')
                ->content(fn (Get $get): string => static::previewLabel($get, 'net_payable_usd')),
            Select::make('assignee_type')
                ->label('المستفيد')
                ->options(function (Get $get): array {
                    $user = Auth::user();
                    $machine = filled($get('atm_machine_id'))
                        ? AtmMachine::findAccessible(
                            $user instanceof User ? $user : null,
                            $get('atm_machine_id'),
                        )
                        : null;

                    return AtmAssigneeType::optionsForMachine(
                        $machine instanceof AtmMachine ? $machine : null,
                    );
                })
                ->required()
                ->live()
                ->disabled()
                ->dehydrated()
                ->helperText(fn (Get $get): string => static::machineForcesOffice($get('atm_machine_id'))
                    ? 'الماكينة مربوطة بمكتب خارجي؛ المستفيد هو هذا المكتب.'
                    : 'بدون مكتب خارجي يكون المستفيد «فرعنا»، والصافي يُضاف لرصيد الماكينة ويُصرَف كاشاً لزبون عام.')
                ->native(false),
            Select::make('branch_id')
                ->label('الفرع')
                ->options(fn (): array => Branch::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->visible(false)
                ->dehydrated()
                ->native(false),
            Select::make('external_office_id')
                ->label('المكتب الخارجي')
                ->options(fn (): array => ExternalOffice::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->visible(fn (Get $get): bool => static::machineForcesOffice($get('atm_machine_id')))
                ->disabled()
                ->dehydrated()
                ->native(false),
            Textarea::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('day_number')
                    ->label('السحبة')
                    ->formatStateUsing(fn (AtmWithdrawal $record): string => $record->label())
                    ->wrapHeader(false),
                TextColumn::make('dailyMovement.serial')
                    ->label('الحركة')
                    ->placeholder('—')
                    ->wrapHeader(false),
                TextColumn::make('withdrawal_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->wrapHeader(false),
                TextColumn::make('machine.name')
                    ->label('الماكينة')
                    ->wrapHeader(false),
                static::amountColumn('lyd_amount', 'الدينار', 3),
                static::amountColumn('rate', 'السعر', 6),
                static::amountColumn('usd_amount', 'الدولار', 3),
                static::amountColumn('our_fee_usd', 'عمولتنا', 3),
                static::amountColumn('bank_fee_usd', 'عمولة المصرف', 3),
                static::amountColumn('net_payable_usd', 'صافي السحب', 3),
                static::amountColumn('payable_remaining_usd', 'المتبقي', 3),
                TextColumn::make('assignee')
                    ->label('المستفيد')
                    ->state(fn (AtmWithdrawal $record): string => $record->assigneeLabel())
                    ->wrapHeader(false),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                static::deliverCashAction(),
                ViewAction::make(),
            ]);
    }

    private static function amountColumn(string $name, string $label, int $decimals): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->formatStateUsing(fn (mixed $state): string => Numbers::format($state, $decimals))
            ->alignEnd()
            ->wrapHeader(false)
            ->extraHeaderAttributes(['style' => 'white-space:nowrap;text-align:center;'])
            ->extraCellAttributes(['style' => 'white-space:nowrap;font-variant-numeric:tabular-nums;direction:ltr;text-align:right;']);
    }

    public static function deliverCashAction(): Action
    {
        return Action::make('deliverCash')
            ->label('تسليم كاش')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (AtmWithdrawal $record): bool => static::canSettleCash($record))
            ->form([
                Select::make('cashier_vault_id')
                    ->label('خزينة الصراف')
                    ->options(fn (): array => CashierVault::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->required(fn (): bool => ! (Auth::user() instanceof User && Auth::user()->role === UserRole::Cashier))
                    ->visible(fn (): bool => ! (Auth::user() instanceof User && Auth::user()->role === UserRole::Cashier))
                    ->searchable()
                    ->native(false),
                TextInput::make('amount_usd')
                    ->label('المبلغ بالدولار')
                    ->numeric()
                    ->minValue(0.001)
                    ->required()
                    ->default(fn (AtmWithdrawal $record): string => (string) $record->payable_remaining_usd)
                    ->extraInputAttributes(['data-number-decimals' => '3']),
                Textarea::make('notes')->label('ملاحظات'),
            ])
            ->action(function (AtmWithdrawal $record, array $data): void {
                try {
                    AtmWithdrawalService::deliverCash($record, $data, Auth::user() instanceof User ? Auth::user() : null);
                    Notification::make()->title('تم تسليم الكاش')->success()->send();
                } catch (ValidationException $exception) {
                    Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
                }
            });
    }

    public static function canSettleCash(AtmWithdrawal $record): bool
    {
        return ! OpeningPhase::active()
            && ! WorkDayGate::blocksOperations()
            && $record->settlesByCash()
            && $record->status !== AtmWithdrawalStatus::Settled
            && (float) $record->payable_remaining_usd > 0;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAtmWithdrawals::route('/'),
            'create' => CreateAtmWithdrawal::route('/create'),
            'view' => ViewAtmWithdrawal::route('/{record}'),
        ];
    }

    /**
     * @param  'usd_amount'|'net_payable_usd'|'profit_usd'  $key
     */
    private static function previewLabel(Get $get, string $key): string
    {
        $figures = static::previewFigures($get);

        return $figures === null ? '—' : Numbers::format($figures[$key], 3);
    }

    /**
     * @return array{usd_amount: float, net_payable_usd: float, profit_usd: float}|null
     */
    private static function previewFigures(Get $get): ?array
    {
        $lyd = $get('lyd_amount');
        $rate = $get('rate');
        $ourFee = $get('our_fee_rate');
        $user = Auth::user();
        $machine = AtmMachine::findAccessible(
            $user instanceof User ? $user : null,
            $get('atm_machine_id'),
        );

        if (blank($lyd) || blank($rate) || (float) $rate <= 0) {
            return null;
        }

        return AtmWithdrawalService::figures($lyd, $rate, $ourFee ?? 0, $machine?->bank_fee_rate ?? 0);
    }

    private static function machineForcesOffice(mixed $machineId): bool
    {
        if (blank($machineId)) {
            return false;
        }

        $user = Auth::user();
        $machine = AtmMachine::findAccessible($user instanceof User ? $user : null, $machineId);

        return $machine instanceof AtmMachine && $machine->forcesExternalOffice();
    }

    private static function applyMachineAssignee(mixed $machineId, Set $set): void
    {
        $user = Auth::user();
        $machine = AtmMachine::findAccessible($user instanceof User ? $user : null, $machineId);

        if (! $machine instanceof AtmMachine) {
            $set('assignee_type', AtmAssigneeType::Branch->value);
            $set('branch_id', null);
            $set('external_office_id', null);

            return;
        }

        if ($machine->forcesExternalOffice()) {
            $set('assignee_type', AtmAssigneeType::ExternalOffice->value);
            $set('external_office_id', $machine->external_office_id);
            $set('branch_id', null);

            return;
        }

        $set('assignee_type', AtmAssigneeType::Branch->value);
        $set('branch_id', $machine->branch_id);
        $set('external_office_id', null);
    }
}
