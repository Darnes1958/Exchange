<?php

namespace App\Filament\Resources\CustodyHandovers;

use App\Enums\CustodyMovement;
use App\Enums\UserRole;
use App\Filament\Concerns\ExceptCashiers;
use App\Filament\Forms\TextInput;
use App\Filament\Resources\CustodyHandovers\Pages\CreateCustodyHandover;
use App\Filament\Resources\CustodyHandovers\Pages\ListCustodyHandovers;
use App\Filament\Resources\CustodyHandovers\Pages\ViewCustodyHandover;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\CustodyHandover;
use App\Models\CustodyHandoverLine;
use App\Models\MainVault;
use App\Models\User;
use App\Models\WorkDay;
use App\Support\Numbers;
use App\Support\OpeningPhase;
use App\Support\WorkDayGate;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class CustodyHandoverResource extends Resource
{
    use ExceptCashiers;

    protected static ?string $model = CustodyHandover::class;

    protected static ?string $navigationLabel = 'العهد المالية';

    protected static ?string $modelLabel = 'عهدة';

    protected static ?string $pluralModelLabel = 'العهد المالية';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static string|\UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['dailyMovement', 'lines.currency', 'settlingReturns', 'cashierVault']);
        $user = Auth::user();

        if ($user instanceof User && $user->role === UserRole::Admin && filled($user->operationalBranchId())) {
            $query->whereHas(
                'cashierVault',
                fn (Builder $vaults): Builder => $vaults->where('branch_id', $user->operationalBranchId()),
            );
        }

        return $query;
    }

    public static function canCreate(): bool
    {
        return ! OpeningPhase::active() && WorkDay::current() instanceof WorkDay;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /**
     * @return array<int, string>
     */
    public static function cashierOptions(): array
    {
        $query = CashierVault::query()
            ->where('is_active', true)
            ->with('user')
            ->orderBy('name');

        $user = Auth::user();

        if ($user instanceof User && $user->worksInBranch()) {
            $branchId = $user->operationalBranchId();

            if ($branchId === null) {
                return [];
            }

            $query->where('branch_id', $branchId);
        }

        return $query
            ->get()
            ->mapWithKeys(fn (CashierVault $vault): array => [
                $vault->id => $vault->name.($vault->user ? ' — '.$vault->user->name : ''),
            ])
            ->all();
    }

    /**
     * @return array<string, array{currency_id: int, amount: string, expected_amount: string, variance_display: string, received: bool}>
     */
    public static function cashierVaultLines(mixed $cashierVaultId, mixed $handoverId = null): array
    {
        if (blank($cashierVaultId)) {
            return [];
        }

        $lines = [];
        $openCurrencyIds = [];

        $balances = CashierVaultBalance::query()
            ->where('cashier_vault_id', $cashierVaultId)
            ->where('current_balance', '>', 0)
            ->orderBy('currency_id')
            ->get();

        foreach ($balances as $balance) {
            $amount = Numbers::format($balance->current_balance, 3);
            $openCurrencyIds[] = (int) $balance->currency_id;
            $lines[(string) Str::uuid()] = [
                'currency_id' => (int) $balance->currency_id,
                'amount' => $amount,
                'expected_amount' => $amount,
                'variance_display' => 'مطابق',
                'received' => false,
            ];
        }

        $day = WorkDay::current();

        if (! $day instanceof WorkDay) {
            return $lines;
        }

        $returned = CustodyHandoverLine::query()
            ->whereHas('handover', function (Builder $query) use ($cashierVaultId, $day): void {
                $query->where('type', CustodyMovement::Return->value)
                    ->where('cashier_vault_id', $cashierVaultId)
                    ->where('work_day_id', $day->id);
            })
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (CustodyHandoverLine $line): int => (int) $line->currency_id);

        foreach ($returned as $currencyId => $group) {
            if (in_array((int) $currencyId, $openCurrencyIds, true)) {
                continue;
            }

            $total = $group->sum(fn (CustodyHandoverLine $line): float => (float) $line->amount);
            $amount = Numbers::format($total, 3);
            $lines[(string) Str::uuid()] = [
                'currency_id' => (int) $currencyId,
                'amount' => $amount,
                'expected_amount' => '0.000',
                'variance_display' => static::varianceLabel('0.000', $amount),
                'received' => true,
            ];
        }

        return static::withSelectedHandoverCurrencies($lines, $cashierVaultId, $handoverId);
    }

    /**
     * @param  array<string, array{currency_id: int, amount: string, expected_amount: string, variance_display: string, received: bool}>  $lines
     * @return array<string, array{currency_id: int, amount: string, expected_amount: string, variance_display: string, received: bool}>
     */
    private static function withSelectedHandoverCurrencies(array $lines, mixed $cashierVaultId, mixed $handoverId): array
    {
        if (blank($handoverId)) {
            return $lines;
        }

        $handover = CustodyHandover::query()->with('lines')->find($handoverId);

        if (! $handover instanceof CustodyHandover || $handover->wasReceived() || (int) $handover->cashier_vault_id !== (int) $cashierVaultId) {
            return $lines;
        }

        $present = [];

        foreach ($lines as $line) {
            $present[] = (int) $line['currency_id'];
        }

        foreach ($handover->lines as $line) {
            $currencyId = (int) $line->currency_id;

            if (in_array($currencyId, $present, true)) {
                continue;
            }

            $balance = CashierVaultBalance::query()
                ->where('cashier_vault_id', $cashierVaultId)
                ->where('currency_id', $currencyId)
                ->value('current_balance');

            if ((float) $balance > 0) {
                $amount = Numbers::format($balance, 3);
                $lines[(string) Str::uuid()] = [
                    'currency_id' => $currencyId,
                    'amount' => $amount,
                    'expected_amount' => $amount,
                    'variance_display' => 'مطابق',
                    'received' => false,
                ];

                continue;
            }

            $amount = Numbers::format($line->amount, 3);
            $lines[(string) Str::uuid()] = [
                'currency_id' => $currencyId,
                'amount' => $amount,
                'expected_amount' => '0.000',
                'variance_display' => static::varianceLabel('0.000', $amount),
                'received' => true,
            ];
        }

        return $lines;
    }

    public static function varianceLabel(mixed $expected, mixed $amount): string
    {
        $difference = static::varianceDifference($expected, $amount);

        if (abs($difference) < 0.0005) {
            return 'مطابق';
        }

        $formatted = Numbers::format(abs($difference), 3);

        return $difference > 0 ? 'فائض '.$formatted : 'عجز '.$formatted;
    }

    public static function formatStoredVariance(mixed $variance): string
    {
        if ($variance === null || $variance === '') {
            return '—';
        }

        return static::varianceLabel(0, $variance);
    }

    public static function recordVarianceSummary(CustodyHandover $record): string
    {
        $record->loadMissing('lines.currency');
        $parts = [];

        foreach ($record->lines as $line) {
            $label = static::formatStoredVariance($line->variance_amount);

            if ($label === '—' || $label === 'مطابق') {
                continue;
            }

            $parts[] = '<span style="color:'.static::varianceColor((float) $line->variance_amount).'">'
                .Currency::flagMarkup((string) ($line->currency?->code ?? '')).' '.e($label)
                .'</span>';
        }

        return $parts === [] ? '—' : implode('، ', $parts);
    }

    public static function varianceNoticeHtml(mixed $lines): HtmlString
    {
        $parts = static::varianceParts(is_array($lines) ? $lines : []);

        if ($parts === []) {
            return new HtmlString('<div style="padding:.75rem 1rem;border-radius:.5rem;background:#f0fdf4;color:#166534">المبالغ مطابقة لرصيد خزينة الصراف، ولا يوجد فائض أو عجز.</div>');
        }

        $notice = '';

        foreach (array_values($parts) as $index => $part) {
            if ($index > 0) {
                $notice .= '<span style="color:#64748b">،</span><span style="display:inline-block;width:3em"></span>';
            }

            $notice .= $part;
        }

        return new HtmlString('<div style="padding:.75rem 1rem;border-radius:.5rem;background:#fef2f2;color:#b91c1c;font-weight:700">تنبيه: '.$notice.'</div>');
    }

    public static function isReturnScreen(mixed $livewire): bool
    {
        return $livewire instanceof CreateCustodyHandover
            && $livewire->movement === CustodyMovement::Return->value;
    }

    /**
     * @param  array<int|string, mixed>  $lines
     * @return list<string>
     */
    private static function varianceParts(array $lines): array
    {
        $currencyIds = [];

        foreach ($lines as $line) {
            if (is_array($line) && filled($line['currency_id'] ?? null)) {
                $currencyIds[] = (int) $line['currency_id'];
            }
        }

        $codes = $currencyIds === []
            ? collect()
            : Currency::query()->whereIn('id', $currencyIds)->pluck('code', 'id');

        $parts = [];

        foreach ($lines as $line) {
            if (! is_array($line) || blank($line['currency_id'] ?? null)) {
                continue;
            }

            $difference = static::varianceDifference($line['expected_amount'] ?? 0, $line['amount'] ?? 0);

            if (abs($difference) < 0.0005) {
                continue;
            }

            $code = (string) ($codes[(int) $line['currency_id']] ?? '');
            $parts[] = '<span style="color:'.static::varianceColor($difference).'">'
                .Currency::flagMarkup($code).' '.e(static::varianceLabel($line['expected_amount'] ?? 0, $line['amount'] ?? 0))
                .'</span>';
        }

        return $parts;
    }

    private static function varianceColor(float $difference): string
    {
        return $difference > 0 ? '#1d4ed8' : '#b91c1c';
    }

    private static function varianceDifference(mixed $expected, mixed $amount): float
    {
        $normalize = fn (mixed $value): float => (float) str_replace([',', ' '], '', trim((string) $value));

        return round($normalize($amount) - $normalize($expected), 3);
    }

    private static function lineIsReceived(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return list<Hidden|Placeholder|Select|TextInput>
     */
    private static function lineFields(bool $return): array
    {
        $fields = [];

        if ($return) {
            $fields[] = Hidden::make('received')->default(false)->dehydrated(false);
        }

        $fields[] = Select::make('currency_id')
            ->label('العملة')
            ->hiddenLabel()
            ->allowHtml()
            ->options(fn (): array => Currency::query()
                ->orderBy('id')
                ->get()
                ->mapWithKeys(fn (Currency $currency): array => [
                    $currency->id => $currency->decoratedLabel($currency->code.' — '.$currency->name),
                ])
                ->all())
            ->searchable()
            ->required()
            ->live()
            ->afterStateUpdated(function (Get $get, Set $set, mixed $state) use ($return): void {
                if (! $return) {
                    return;
                }

                $expected = '0.000';
                $vaultId = $get('../../cashier_vault_id');

                if (filled($vaultId) && filled($state)) {
                    $balance = CashierVaultBalance::query()
                        ->where('cashier_vault_id', $vaultId)
                        ->where('currency_id', $state)
                        ->value('current_balance');
                    $expected = Numbers::format($balance ?? 0, 3);
                }

                $set('expected_amount', $expected);
                $set('variance_display', static::varianceLabel($expected, $get('amount')));
            })
            ->disableOptionsWhenSelectedInSiblingRepeaterItems();

        if ($return) {
            $fields[] = TextInput::make('expected_amount')
                ->label('رصيد الخزينة')
                ->hiddenLabel()
                ->disabled()
                ->dehydrated(false);
        }

        $fields[] = TextInput::make('amount')
            ->label('المبلغ')
            ->hiddenLabel()
            ->numeric()
            ->minValue(0)
            ->validationMessages([
                'min' => 'المبلغ لا يمكن أن يكون سالباً.',
            ])
            ->required()
            ->live(onBlur: true)
            ->afterStateUpdated(function (Get $get, Set $set) use ($return): void {
                if (! $return) {
                    return;
                }

                $set('variance_display', static::varianceLabel($get('expected_amount'), $get('amount')));
            })
            ->extraInputAttributes(['data-number-decimals' => '3']);

        if ($return) {
            $fields[] = TextInput::make('variance_display')
                ->label('الفرق')
                ->hiddenLabel()
                ->disabled()
                ->dehydrated(false);
            $fields[] = Placeholder::make('receipt_mark')
                ->label('الحالة')
                ->hiddenLabel()
                ->content(fn (Get $get): HtmlString => static::lineIsReceived($get('received'))
                    ? new HtmlString('<span style="color:#15803d;font-weight:700">✓ مستلمة</span>')
                    : new HtmlString('<span style="color:#b45309;font-weight:700">قائمة</span>'));
        }

        return $fields;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Placeholder::make('work_day_notice')
                ->label('العمل اليومي')
                ->content(function (mixed $livewire): string {
                    $workDay = WorkDay::current();

                    if (! $workDay instanceof WorkDay) {
                        return 'لا يوجد عمل يومي مفتوح. افتتح العمل اليومي قبل تسليم العهد أو استلامها.';
                    }

                    $date = $workDay->work_date?->format('Y-m-d');

                    if (WorkDayGate::blocksOperations()) {
                        return 'تاريخ اليوم لا يطابق '.$date.'. يُسمح الآن باستلام العهد فقط.';
                    }

                    $action = $livewire instanceof CreateCustodyHandover && $livewire->movement === CustodyMovement::Return->value
                        ? 'هذه الشاشة لاستلام العهد من الصراف وإعادتها إلى الخزينة الرئيسية.'
                        : 'هذه الشاشة لتسليم العهد من الخزينة الرئيسية إلى الصراف.';

                    return 'العمل اليومي مفتوح بتاريخ '.$date.'. '.$action;
                }),
            Select::make('type')
                ->label('الحركة')
                ->options(CustodyMovement::options())
                ->disabled()
                ->dehydrated(false)
                ->visible(fn (string $operation): bool => $operation !== 'create'),
            Select::make('cashier_vault_id')
                ->label('الصراف')
                ->options(static::cashierOptions())
                ->searchable()
                ->required()
                ->default(fn (mixed $livewire): ?int => $livewire instanceof CreateCustodyHandover ? $livewire->cashierVaultId : null)
                ->dehydrated()
                ->live()
                ->afterStateUpdated(function (Set $set, mixed $state, mixed $livewire): void {
                    if (! $livewire instanceof CreateCustodyHandover || $livewire->movement !== CustodyMovement::Return->value) {
                        return;
                    }

                    if (blank($state) && filled($livewire->cashierVaultId)) {
                        $set('cashier_vault_id', $livewire->cashierVaultId);
                        $set('lines', static::cashierVaultLines($livewire->cashierVaultId, $livewire->handoverId));

                        return;
                    }

                    $set('lines', static::cashierVaultLines($state, $livewire->handoverId));
                }),
            Select::make('main_vault_id')
                ->label('الخزينة الرئيسية')
                ->options(fn (): array => MainVault::query()->orderBy('name')->pluck('name', 'id')->all())
                ->visible(fn (string $operation): bool => $operation !== 'create')
                ->disabled()
                ->dehydrated(false),
            TextInput::make('notes')
                ->label('ملاحظات')
                ->columnSpanFull(),
            Placeholder::make('variance_notice')
                ->label('الفائض والعجز')
                ->visible(fn (mixed $livewire): bool => static::isReturnScreen($livewire))
                ->content(fn (Get $get): HtmlString => static::varianceNoticeHtml($get('lines'))),
            Repeater::make('lines')
                ->label('العملات')
                ->default(function (mixed $livewire): array {
                    if (! $livewire instanceof CreateCustodyHandover || $livewire->movement !== CustodyMovement::Return->value || blank($livewire->cashierVaultId)) {
                        return [];
                    }

                    return static::cashierVaultLines($livewire->cashierVaultId, $livewire->handoverId);
                })
                ->helperText(fn (mixed $livewire): ?string => static::isReturnScreen($livewire)
                    ? null
                    : 'كل مبلغ يُضاف إلى رصيد الصراف ويُخصم من الخزينة الرئيسية.')
                ->visible(fn (string $operation): bool => $operation === 'create')
                ->addActionLabel('إضافة عملة')
                ->reorderable(false)
                ->live()
                ->columnSpanFull()
                ->table(function (mixed $livewire): array {
                    $columns = [
                        TableColumn::make('العملة')->markAsRequired(),
                    ];

                    if (static::isReturnScreen($livewire)) {
                        $columns[] = TableColumn::make('رصيد الخزينة');
                    }

                    $columns[] = TableColumn::make('المبلغ')->markAsRequired();

                    if (static::isReturnScreen($livewire)) {
                        $columns[] = TableColumn::make('الفرق');
                        $columns[] = TableColumn::make('الحالة');
                    }

                    return $columns;
                })
                ->components(fn (mixed $livewire): array => static::lineFields(static::isReturnScreen($livewire))),
            Repeater::make('stored_lines')
                ->label('العملات')
                ->relationship('lines')
                ->visible(fn (string $operation): bool => $operation !== 'create')
                ->addable(false)
                ->deletable(false)
                ->reorderable(false)
                ->columnSpanFull()
                ->table([
                    TableColumn::make('العملة'),
                    TableColumn::make('المبلغ'),
                    TableColumn::make('رصيد الخزينة'),
                    TableColumn::make('الفرق'),
                ])
                ->components([
                    Select::make('currency_id')
                        ->label('العملة')
                        ->hiddenLabel()
                        ->options(fn (): array => Currency::query()->orderBy('id')->pluck('code', 'id')->all())
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('amount')
                        ->label('المبلغ')
                        ->hiddenLabel()
                        ->numeric()
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('expected_amount')
                        ->label('رصيد الخزينة')
                        ->hiddenLabel()
                        ->disabled()
                        ->dehydrated(false)
                        ->formatStateUsing(fn (mixed $state): string => filled($state) ? Numbers::format($state, 3) : '—'),
                    TextInput::make('variance_amount')
                        ->label('الفرق')
                        ->hiddenLabel()
                        ->disabled()
                        ->dehydrated(false)
                        ->formatStateUsing(fn (mixed $state): string => static::formatStoredVariance($state)),
                ]),
        ]);
    }

    public static function settlementColumn(): TextColumn
    {
        return TextColumn::make('settlement')
            ->label('الحالة')
            ->badge()
            ->state(fn (CustodyHandover $record): string => $record->wasReceived() ? 'مستلمة' : 'قائمة')
            ->icon(fn (CustodyHandover $record): string => $record->wasReceived()
                ? 'heroicon-o-check-circle'
                : 'heroicon-o-clock')
            ->color(fn (CustodyHandover $record): string => $record->wasReceived() ? 'success' : 'warning');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('dailyMovement.serial')->label('الحركة')->placeholder('—')->searchable(),
                TextColumn::make('id')->label('الرقم'),
                TextColumn::make('workDay.work_date')->label('اليوم')->date('Y-m-d'),
                TextColumn::make('type')
                    ->label('الحركة')
                    ->formatStateUsing(fn (CustodyMovement|string|null $state): string => $state instanceof CustodyMovement ? $state->label() : (string) $state),
                static::settlementColumn(),
                TextColumn::make('cashierVault.name')->label('الصراف'),
                TextColumn::make('mainVault.name')->label('الخزينة الرئيسية'),
                TextColumn::make('user_name')->label('بواسطة'),
                TextColumn::make('variance_summary')
                    ->label('الفائض والعجز')
                    ->html()
                    ->state(fn (CustodyHandover $record): string => static::recordVarianceSummary($record)),
                TextColumn::make('created_at')->label('الوقت')->dateTime('Y-m-d H:i'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                Action::make('receiveCustody')
                    ->label('استلام')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->iconButton()
                    ->color('success')
                    ->visible(fn (CustodyHandover $record): bool => ! $record->wasReceived() && static::canCreate())
                    ->url(fn (CustodyHandover $record): string => static::getUrl('create', [
                        'type' => CustodyMovement::Return->value,
                        'cashier' => $record->cashier_vault_id,
                        'handover' => $record->id,
                    ])),
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustodyHandovers::route('/'),
            'create' => CreateCustodyHandover::route('/create'),
            'view' => ViewCustodyHandover::route('/{record}'),
        ];
    }
}
