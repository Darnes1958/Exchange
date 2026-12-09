<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExceptCashiers;
use App\Services\BalanceReport as BalanceReportData;
use App\Services\BalanceReportPdf;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class BalanceReport extends Page
{
    use ExceptCashiers;

    protected static ?string $navigationLabel = 'تقرير الأرصدة';

    protected static ?string $title = 'تقرير الأرصدة';

    protected static string|\UnitEnum|null $navigationGroup = 'التقارير';

    protected static ?int $navigationSort = 1;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    public bool $includeZeroBalances = false;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportPdf')
                ->label('تصدير PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(function () {
                    $binary = BalanceReportPdf::binary($this->includeZeroBalances);

                    return response()->streamDownload(function () use ($binary): void {
                        echo $binary;
                    }, 'تقرير-الأرصدة.pdf', [
                        'Content-Type' => 'application/pdf',
                    ]);
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $sections = BalanceReportData::sections($this->includeZeroBalances);

        return $schema->components([
            View::make('filament.balance-report')
                ->viewData([
                    'sections' => $sections,
                    'totals' => BalanceReportData::totals($sections),
                    'capital' => BalanceReportData::capital($sections),
                ]),
        ]);
    }
}
