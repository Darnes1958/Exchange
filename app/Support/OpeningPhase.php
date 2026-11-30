<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OpeningPhase
{
    public static function active(): bool
    {
        $connection = self::connection();

        if (! Schema::connection($connection)->hasTable('company_settings')
            || ! Schema::connection($connection)->hasColumn('company_settings', 'opening_phase')) {
            return false;
        }

        $phase = DB::connection($connection)->table('company_settings')->value('opening_phase');

        return $phase === null || filter_var($phase, FILTER_VALIDATE_BOOLEAN);
    }

    public static function canEditOpeningBalances(): bool
    {
        if (self::columnExists()) {
            return self::active();
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            return true;
        }

        return $user->canAdjustCarriedBalance();
    }

    public static function assertOperationsAllowed(): void
    {
        if (! self::active()) {
            return;
        }

        throw ValidationException::withMessages([
            'opening_phase' => 'المنظومة في مرحلة الرصيد الإفتتاحي. تتوقف العمليات حتى ينهي المدير العام هذه المرحلة.',
        ]);
    }

    public static function close(?User $user): void
    {
        if (! $user instanceof User || $user->role !== UserRole::SupperAdmin) {
            throw ValidationException::withMessages([
                'opening_phase' => 'إنهاء مرحلة الرصيد الإفتتاحي من صلاحية المدير العام فقط.',
            ]);
        }

        if (! self::active()) {
            return;
        }

        $setting = CompanySetting::current();
        $setting->opening_phase = false;
        $setting->save();
    }

    private static function columnExists(): bool
    {
        $connection = self::connection();

        return Schema::connection($connection)->hasTable('company_settings')
            && Schema::connection($connection)->hasColumn('company_settings', 'opening_phase');
    }

    private static function connection(): string
    {
        return (new CompanySetting)->getConnectionName() ?? (string) config('database.default');
    }
}
