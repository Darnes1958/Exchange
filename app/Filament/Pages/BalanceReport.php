<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExceptCashiers;
use App\Services\BalanceReport as BalanceReportData;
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

    public function content(Schema $schema): Schema
    {
        $sections = BalanceReportData::sections();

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
