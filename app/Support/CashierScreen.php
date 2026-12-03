<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class CashierScreen
{
    public static function isCashier(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->role === UserRole::Cashier;
    }
}
