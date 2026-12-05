<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\CashiersOnly;
use App\Models\User;
use App\Services\CashierDaySummary;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class CashierDailyMovement extends Page
{
    use CashiersOnly;

    protected static ?string $navigationLabel = 'حركة اليوم';

    protected static ?string $title = 'حركة اليوم';

    protected static ?string $slug = 'cashier-daily-movement';

    protected static ?int $navigationSort = 6;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    public function content(Schema $schema): Schema
    {
        $user = Auth::user();
        $summary = $user instanceof User
            ? CashierDaySummary::present($user)
            : ['day' => null, 'rows' => [], 'movements' => collect()];

        return $schema->components([
            View::make('filament.cashier-daily-movement')
                ->viewData($summary),
        ]);
    }
}
