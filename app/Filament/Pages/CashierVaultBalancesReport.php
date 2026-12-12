<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExceptCashiers;
use App\Models\User;
use App\Services\CashierVaultBalancesReport as CashierVaultBalancesReportData;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class CashierVaultBalancesReport extends Page
{
    use ExceptCashiers;

    protected static ?string $navigationLabel = 'أرصدة خزائن الصرافين';

    protected static ?string $title = 'أرصدة خزائن الصرافين';

    protected static ?string $slug = 'cashier-vault-balances-report';

    protected static string|\UnitEnum|null $navigationGroup = 'التقارير';

    protected static ?int $navigationSort = 2;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wallet';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('تحديث')
                ->icon('heroicon-o-arrow-path')
                ->action(fn () => null),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $user = Auth::user();

        return $schema->components([
            View::make('filament.cashier-vault-balances-report')
                ->viewData([
                    'report' => CashierVaultBalancesReportData::present(
                        $user instanceof User ? $user : null,
                    ),
                ]),
        ]);
    }
}
