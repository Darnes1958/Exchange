<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BranchDailyMovementsWidget;
use App\Filament\Widgets\CashierVaultBalanceWidget;
use App\Filament\Widgets\CashierVaultsBalancesWidget;
use App\Filament\Widgets\CentralBankRatesWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class Dashboard extends BaseDashboard
{
    protected static bool $isDiscovered = false;

    /**
     * @return int | array<string, ?int>
     */
    public function getColumns(): int | array
    {
        return 1;
    }

    /**
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            CashierVaultBalanceWidget::class,
            CentralBankRatesWidget::class,
            CashierVaultsBalancesWidget::class,
            BranchDailyMovementsWidget::class,
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getWidgetsContentComponent(),
        ]);
    }

    public function getWidgetsContentComponent(): Component
    {
        if (CashierVaultBalanceWidget::canView()) {
            return Grid::make(1)->schema(
                fn (): array => $this->getWidgetsSchemaComponents([
                    CashierVaultBalanceWidget::class,
                ]),
            );
        }

        // في RTL: العمود الأول يمين الشاشة، والثاني يسارها.
        return Grid::make([
            'default' => 1,
            'lg' => 2,
        ])->schema([
            Grid::make(1)->schema(
                fn (): array => $this->getWidgetsSchemaComponents([
                    CentralBankRatesWidget::class,
                ]),
            ),
            Grid::make(1)->schema(
                fn (): array => $this->getWidgetsSchemaComponents([
                    CashierVaultsBalancesWidget::class,
                    BranchDailyMovementsWidget::class,
                ]),
            ),
        ]);
    }
}
