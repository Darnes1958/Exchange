<?php

namespace App\Providers;

use App\Database\SqlServerOdbcConnection;
use App\Livewire\MovementNumberPrompt;
use App\Support\CashierMovementNotice;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Tables\Table;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

use function Livewire\before;
use function Livewire\store;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Connection::resolverFor('sqlsrv', function ($connection, $database, $prefix, $config) {
            return new SqlServerOdbcConnection($connection, $database, $prefix, $config);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Number::useLocale('en');
        DateTimePicker::configureUsing(fn (DateTimePicker $picker) => $picker->native(false));
        Table::configureUsing(fn (Table $table) => $table
            ->defaultNumberLocale('en')
            ->pluralModelLabel('الصفحات')
            ->emptyStateHeading('لا توجد بيانات')
            ->defaultKeySort(false));

        $this->announceCashierMovementNumbers();
    }

    /**
     * بعد حفظ عملية الصراف تُعرض أرقام الحركة في نافذة تبقى حتى يضغط موافق.
     * الصفحة التي تنتقل لقائمة لا تسحب الرقم، فيظهر على الشاشة التالية.
     */
    private function announceCashierMovementNumbers(): void
    {
        before('dehydrate', function (object $component): void {
            if (! $component instanceof Component || $component instanceof MovementNumberPrompt) {
                return;
            }

            if (! CashierMovementNotice::pending()) {
                return;
            }

            if (filled(store($component)->get('redirect'))) {
                return;
            }

            $component->dispatch('cashier-movement-number');
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
