<?php

namespace App\Filament\Concerns;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

trait ShowsInCashierVisaGroup
{
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        $user = Auth::user();

        if ($user instanceof User && $user->role === UserRole::Cashier) {
            return 'الفيزا';
        }

        return static::$navigationGroup;
    }

    public static function getNavigationSort(): ?int
    {
        $user = Auth::user();

        if ($user instanceof User && $user->role === UserRole::Cashier && isset(static::$cashierNavigationSort)) {
            return static::$cashierNavigationSort;
        }

        return static::$navigationSort;
    }
}
