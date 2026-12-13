<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Models\Currency;
use App\Models\User;
use App\Services\CentralBankRateService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

class CentralBankRatesWidget extends TableWidget
{
    protected static ?int $sort = -20;

    /** @var int|string|array<string, int|string|null>|null */
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->role !== UserRole::Cashier;
    }

    public function table(Table $table): Table
    {
        $rates = app(CentralBankRateService::class)->latest();

        return $table
            ->heading('أسعار مصرف ليبيا المركزي')
            ->description($rates['date']
                ? 'بتاريخ '.$rates['date']
                : ($rates['error'] ?? 'لا توجد أسعار.'))
            ->records(fn (): array => $rates['rows'])
            ->columns([
                TextColumn::make('currency')
                    ->label('العملة')
                    ->alignStart()
                    ->html()
                    ->formatStateUsing(fn (mixed $state, array $record): HtmlString => $this->currencyHtml($state, $record))
                    ->extraHeaderAttributes(['style' => 'text-align:right !important;padding:.35rem .5rem !important;white-space:nowrap;'])
                    ->extraCellAttributes(['style' => 'text-align:right !important;padding:.3rem .5rem !important;white-space:nowrap;']),
                TextColumn::make('buy')
                    ->label('شراء')
                    ->alignCenter()
                    ->formatStateUsing(fn (mixed $state): HtmlString => $this->rateHtml($state))
                    ->extraHeaderAttributes(['style' => 'text-align:center !important;padding:.35rem .3rem !important;width:1%;'])
                    ->extraCellAttributes(['style' => 'text-align:center !important;padding:.3rem .3rem !important;width:1%;']),
                TextColumn::make('average')
                    ->label('متوسط')
                    ->alignCenter()
                    ->formatStateUsing(fn (mixed $state): HtmlString => $this->rateHtml($state))
                    ->extraHeaderAttributes(['style' => 'text-align:center !important;padding:.35rem .3rem !important;width:1%;'])
                    ->extraCellAttributes(['style' => 'text-align:center !important;padding:.3rem .3rem !important;width:1%;']),
                TextColumn::make('sell')
                    ->label('بيع')
                    ->alignCenter()
                    ->formatStateUsing(fn (mixed $state): HtmlString => $this->rateHtml($state))
                    ->extraHeaderAttributes(['style' => 'text-align:center !important;padding:.35rem .3rem !important;width:1%;'])
                    ->extraCellAttributes(['style' => 'text-align:center !important;padding:.3rem .3rem !important;width:1%;']),
            ])
            ->paginated(false)
            ->emptyStateHeading($rates['error'] ?? 'لا توجد أسعار');
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function currencyHtml(mixed $state, array $record): HtmlString
    {
        $code = strtoupper(trim((string) ($record['code'] ?? '')));
        $name = trim((string) $state);
        $label = $name !== '' ? $name : $code;

        $flag = '<span style="display:inline-flex;width:22px;height:16px;flex-shrink:0;"></span>';

        if ($code !== '') {
            $url = Currency::imageUrlForCode($code);

            if ($url !== null) {
                $flag = '<img src="'.e($url).'" alt="" width="22" height="16" style="width:22px;height:16px;object-fit:cover;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,.12);flex-shrink:0;" />';
            }
        }

        return new HtmlString(
            '<span style="display:flex;direction:rtl;justify-content:flex-start;align-items:center;gap:0.4rem;width:100%;font-size:.82rem;">'
            .$flag
            .'<span style="text-align:right;white-space:nowrap;">'.e($label).'</span>'
            .'</span>'
        );
    }

    private function rateHtml(mixed $state): HtmlString
    {
        $value = trim((string) $state);

        return new HtmlString(
            '<span style="display:inline-block;direction:ltr;font-variant-numeric:tabular-nums;font-size:.85rem;min-width:3.25rem;text-align:center;">'
            .e($value !== '' ? $value : '—')
            .'</span>'
        );
    }
}
