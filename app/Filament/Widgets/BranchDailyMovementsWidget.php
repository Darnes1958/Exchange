<?php

namespace App\Filament\Widgets;

use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Models\Currency;
use App\Models\CustodyHandover;
use App\Models\CustodyHandoverLine;
use App\Models\DailyMovement;
use App\Models\User;
use App\Models\WorkDay;
use App\Support\Numbers;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class BranchDailyMovementsWidget extends TableWidget
{
    protected static ?int $sort = -18;

    /** @var int|string|array<string, int|string|null>|null */
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->role !== UserRole::Cashier;
    }

    public function table(Table $table): Table
    {
        $user = Auth::user();
        $day = WorkDay::current();
        $branchId = $user instanceof User ? $user->operationalBranchId() : null;

        $movements = DailyMovement::query()
            ->with([
                'movable' => function ($morphTo): void {
                    $morphTo->morphWith([
                        CustodyHandover::class => ['lines.currency'],
                    ]);
                },
            ])
            ->when(
                $day instanceof WorkDay,
                fn ($q) => $q->where('work_day_id', $day->id),
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->when(
                $user instanceof User && $user->role === UserRole::Admin && $branchId !== null,
                fn ($q) => $q->where('branch_id', $branchId),
            )
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        $records = [];

        foreach ($movements as $movement) {
            foreach ($this->rowsForMovement($movement) as $row) {
                $records[] = $row;

                if (count($records) >= 25) {
                    break 2;
                }
            }
        }

        $description = $day instanceof WorkDay
            ? 'يوم '.$day->work_date?->format('Y-m-d')
            : 'لا يوجد يوم عمل مفتوح';

        return $table
            ->heading('الحركة اليومية')
            ->description($description)
            ->records(fn (): array => $records)
            ->columns([
                TextColumn::make('kind')
                    ->label('النوع')
                    ->extraHeaderAttributes(['style' => 'text-align:right !important;padding:.4rem .45rem !important;'])
                    ->extraCellAttributes(['style' => 'text-align:right !important;padding:.3rem .45rem !important;font-size:.8rem;white-space:nowrap;']),
                TextColumn::make('title')
                    ->label('البيان')
                    ->html()
                    ->wrap()
                    ->extraHeaderAttributes(['style' => 'text-align:right !important;padding:.4rem .45rem !important;'])
                    ->extraCellAttributes(['style' => 'text-align:right !important;padding:.3rem .45rem !important;font-size:.8rem;']),
                TextColumn::make('amount')
                    ->label('المبلغ')
                    ->alignCenter()
                    ->formatStateUsing(fn (mixed $state, array $record): HtmlString => $this->amountHtml($state, $record['currency_code'] ?? null))
                    ->extraHeaderAttributes(['style' => 'text-align:center !important;padding:.4rem .35rem !important;'])
                    ->extraCellAttributes(['style' => 'text-align:center !important;padding:.3rem .35rem !important;']),
            ])
            ->paginated(false)
            ->emptyStateHeading($day instanceof WorkDay ? 'لا حركات لهذا اليوم' : 'لا يوجد يوم عمل مفتوح');
    }

    /**
     * @return list<array{__key: string, kind: string, title: string, amount: mixed, currency_code: string|null}>
     */
    private function rowsForMovement(DailyMovement $movement): array
    {
        $kind = $movement->kind instanceof DailyMovementKind
            ? $movement->kind
            : DailyMovementKind::tryFrom((string) $movement->kind);

        $kindLabel = $kind?->label() ?? (string) $movement->kind;

        if (in_array($kind, [DailyMovementKind::CustodyIssue, DailyMovementKind::CustodyReturn], true)
            && $movement->movable instanceof CustodyHandover) {
            $handover = $movement->movable;
            $lines = $handover->lines;

            if ($lines->isEmpty()) {
                return [[
                    '__key' => (string) $movement->id,
                    'kind' => $kindLabel,
                    'title' => $kindLabel,
                    'amount' => null,
                    'currency_code' => null,
                ]];
            }

            return $lines
                ->values()
                ->map(function (CustodyHandoverLine $line, int $index) use ($movement, $kindLabel): array {
                    $code = strtoupper(trim((string) ($line->currency?->code ?? '')));
                    $flag = $code !== '' ? Currency::flagMarkup($code) : '';
                    $title = $kindLabel.($code !== '' ? ' — '.$code : '');

                    return [
                        '__key' => $movement->id.'-'.$line->id.'-'.$index,
                        'kind' => $kindLabel,
                        'title' => $flag !== ''
                            ? '<span style="display:inline-flex;direction:rtl;align-items:center;gap:.35rem;">'
                                .$flag
                                .'<span>'.e($title).'</span>'
                                .'</span>'
                            : e($title),
                        'amount' => $line->amount,
                        'currency_code' => $code !== '' ? $code : null,
                    ];
                })
                ->all();
        }

        return [[
            '__key' => (string) $movement->id,
            'kind' => $kindLabel,
            'title' => e((string) $movement->title),
            'amount' => $movement->amount,
            'currency_code' => $this->amountCurrencyCode($kind),
        ]];
    }

    private function amountCurrencyCode(?DailyMovementKind $kind): string
    {
        return match ($kind) {
            DailyMovementKind::AtmWithdrawal,
            DailyMovementKind::AtmCashDelivery,
            DailyMovementKind::AtmOfficeSettlement,
            DailyMovementKind::AtmExternalFunding,
            DailyMovementKind::AtmBankFee,
            DailyMovementKind::VisaWithdrawal => 'USD',
            default => 'LYD',
        };
    }

    private function amountHtml(mixed $state, mixed $currencyCode = null): HtmlString
    {
        if ($state === null || $state === '') {
            return new HtmlString('<span style="opacity:.55;">—</span>');
        }

        $amount = round((float) $state, 3);
        $color = $amount < 0 ? 'color:#dc2626;font-weight:700;' : '';
        $suffix = $this->currencySuffix($currencyCode);

        return new HtmlString(
            '<span style="display:inline-flex;align-items:baseline;justify-content:center;gap:.25rem;direction:ltr;font-variant-numeric:tabular-nums;font-size:.8rem;'.$color.'">'
            .($suffix !== '' ? '<span style="opacity:.75;font-size:.75rem;">'.e($suffix).'</span>' : '')
            .'<span>'.e(Numbers::format($amount, 3)).'</span>'
            .'</span>'
        );
    }

    private function currencySuffix(mixed $currencyCode): string
    {
        $code = strtoupper(trim((string) $currencyCode));

        return match ($code) {
            'LYD' => 'د.ل',
            'USD' => '$',
            'EUR' => '€',
            'GBP' => '£',
            '' => '',
            default => $code,
        };
    }
}
