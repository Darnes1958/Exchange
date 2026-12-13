<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Models\Currency;
use App\Models\User;
use App\Services\CashierVaultBalancesReport;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class CashierVaultsBalancesWidget extends TableWidget
{
    protected static ?int $sort = -19;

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
        $report = CashierVaultBalancesReport::present(
            $user instanceof User ? $user : null,
            currencyCodes: ['LYD', 'USD', 'EUR'],
        );

        $records = [];

        foreach ($report['rows'] as $row) {
            $balances = [];

            foreach ($report['currencies'] as $currency) {
                $balances[strtoupper($currency['code'])] = (float) ($row['balances'][$currency['id']] ?? 0);
            }

            $records[] = [
                '__key' => (string) $row['vault_id'],
                'cashier_name' => $row['cashier_name'],
                'vault_name' => $row['vault_name'],
                'is_active' => $row['is_active'],
                'lyd' => $balances['LYD'] ?? 0.0,
                'usd' => $balances['USD'] ?? 0.0,
                'eur' => $balances['EUR'] ?? 0.0,
            ];
        }

        $branchLabel = $report['branch']['name'] ?? 'كل الفروع';

        return $table
            ->heading('خزائن الصرافين')
            ->description('أرصدة الدينار والدولار واليورو — '.$branchLabel)
            ->records(fn (): array => $records)
            ->columns([
                TextColumn::make('cashier_name')
                    ->label('الصراف')
                    ->formatStateUsing(function (mixed $state, array $record): string {
                        $name = (string) $state;

                        return ($record['is_active'] ?? true) ? $name : $name.' (غير نشطة)';
                    })
                    ->extraHeaderAttributes(['style' => 'text-align:right !important;padding:.4rem .5rem !important;'])
                    ->extraCellAttributes(['style' => 'text-align:right !important;padding:.35rem .5rem !important;font-size:.85rem;']),
                TextColumn::make('lyd')
                    ->label(fn (): HtmlString => $this->currencyHeader('LYD'))
                    ->alignCenter()
                    ->html()
                    ->formatStateUsing(fn (mixed $state): HtmlString => $this->amountHtml($state))
                    ->extraHeaderAttributes(['style' => 'text-align:center !important;padding:.4rem .35rem !important;'])
                    ->extraCellAttributes(['style' => 'text-align:center !important;padding:.35rem .35rem !important;']),
                TextColumn::make('usd')
                    ->label(fn (): HtmlString => $this->currencyHeader('USD'))
                    ->alignCenter()
                    ->html()
                    ->formatStateUsing(fn (mixed $state): HtmlString => $this->amountHtml($state))
                    ->extraHeaderAttributes(['style' => 'text-align:center !important;padding:.4rem .35rem !important;'])
                    ->extraCellAttributes(['style' => 'text-align:center !important;padding:.35rem .35rem !important;']),
                TextColumn::make('eur')
                    ->label(fn (): HtmlString => $this->currencyHeader('EUR'))
                    ->alignCenter()
                    ->html()
                    ->formatStateUsing(fn (mixed $state): HtmlString => $this->amountHtml($state))
                    ->extraHeaderAttributes(['style' => 'text-align:center !important;padding:.4rem .35rem !important;'])
                    ->extraCellAttributes(['style' => 'text-align:center !important;padding:.35rem .35rem !important;']),
            ])
            ->paginated(false)
            ->emptyStateHeading('لا توجد خزائن صرافين');
    }

    private function currencyHeader(string $code): HtmlString
    {
        $url = Currency::imageUrlForCode($code);
        $flag = $url !== null
            ? '<img src="'.e($url).'" alt="" width="22" height="16" style="width:22px;height:16px;object-fit:cover;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,.12);" />'
            : '';

        return new HtmlString(
            '<span style="display:inline-flex;align-items:center;justify-content:center;gap:.3rem;">'
            .$flag
            .'<span>'.e($code).'</span>'
            .'</span>'
        );
    }

    private function amountHtml(mixed $state): HtmlString
    {
        $amount = round((float) $state, 3);
        $color = $amount < 0 ? 'color:#dc2626;font-weight:700;' : '';

        return new HtmlString(
            '<span style="display:inline-block;direction:ltr;font-variant-numeric:tabular-nums;font-size:.85rem;min-width:3.5rem;text-align:center;'.$color.'">'
            .e(CashierVaultBalancesReport::formatAmount($amount))
            .'</span>'
        );
    }
}
