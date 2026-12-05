<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\CashierDaySummary;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class CashierVaultBalanceWidget extends Widget
{
    protected static ?int $sort = -30;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.cashier-vault-balance';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->role === UserRole::Cashier;
    }

    /**
     * @return array{lyd: string, usd: string}
     */
    public function balances(): array
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->role !== UserRole::Cashier) {
            return ['lyd' => '0.000', 'usd' => '0.000'];
        }

        return CashierDaySummary::panel($user);
    }
}
