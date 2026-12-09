<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\UserRole;
use App\Filament\Pages\BalanceReport as BalanceReportPage;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerBalance;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\TransferOffice;
use App\Models\User;
use App\Services\BalanceReport;
use App\Services\BalanceReportPdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class BalanceReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('branch_mode', 16)->default('single');
            $table->boolean('opening_phase')->default(false);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->decimal('buy_cash_rate', 18, 6)->nullable();
            $table->decimal('buy_check_rate', 18, 6)->nullable();
            $table->decimal('sell_cash_rate', 18, 6)->nullable();
            $table->decimal('sell_check_rate', 18, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('main_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('main_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('main_vault_id')->constrained('main_vaults');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cashier_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_general')->default(false);
            $table->timestamps();
        });

        Schema::create('customer_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('transfer_offices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });
    }

    public function test_the_report_lists_every_balance_and_totals_each_currency(): void
    {
        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => true,
        ]);
        $branch = Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        $lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'دولار', 'is_active' => true]);

        $vault = MainVault::query()->create([
            'branch_id' => $branch->id,
            'name' => 'الخزينة',
            'is_active' => true,
        ]);
        $main = MainVaultBalance::query()->create([
            'main_vault_id' => $vault->id,
            'currency_id' => $lyd->id,
            'opening_balance' => 100,
        ]);
        $main->setCurrentBalance(80);
        $main->save();
        $usdMain = MainVaultBalance::query()->create([
            'main_vault_id' => $vault->id,
            'currency_id' => $usd->id,
            'opening_balance' => 0,
            'cost_price' => 5.25,
        ]);
        $usdMain->setCurrentBalance(4);
        $usdMain->save();

        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
        ]);
        $cashierVault = CashierVault::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'name' => 'عهدة أحمد',
            'is_active' => true,
        ]);
        $held = new CashierVaultBalance;
        $held->cashier_vault_id = $cashierVault->id;
        $held->currency_id = $lyd->id;
        $held->current_balance = '25.000';
        $held->save();

        $customer = new Customer;
        $customer->forceFill(['name' => 'سالم', 'is_general' => false])->save();
        $customerBalance = CustomerBalance::query()->create([
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'opening_balance' => -10,
        ]);
        $customerBalance->current_balance = '15.000';
        $customerBalance->save();

        $office = TransferOffice::query()->create([
            'name' => 'مكتب طرابلس',
            'opening_balance' => 40,
        ]);
        $office->balance = '10.000';
        $office->save();

        $sections = BalanceReport::sections(true);
        $byTitle = collect($sections)->keyBy('title');

        $this->assertSame(['الخزينة الرئيسية', 'الزبائن', 'المكاتب الداخلية'], $byTitle->keys()->all());
        $mainRows = collect($byTitle['الخزينة الرئيسية']['rows'])->keyBy('currency_id');
        $this->assertEquals(100.0, $mainRows[$lyd->id]['opening']);
        $this->assertEquals(80.0, $mainRows[$lyd->id]['current']);
        $this->assertEquals(1.0, $mainRows[$lyd->id]['price']);
        $this->assertEquals(80.0, $mainRows[$lyd->id]['lyd']);
        $this->assertEquals(4.0, $mainRows[$usd->id]['current']);
        $this->assertEquals(5.25, $mainRows[$usd->id]['price']);
        $this->assertEquals(21.0, $mainRows[$usd->id]['lyd']);
        $this->assertEquals(101.0, $byTitle['الخزينة الرئيسية']['lyd_total']);
        $this->assertEquals(-10.0, $byTitle['الزبائن']['rows'][0]['opening']);
        $this->assertEquals(15.0, $byTitle['الزبائن']['rows'][0]['current']);
        $this->assertEquals(5.25, $byTitle['الزبائن']['rows'][0]['price']);
        $this->assertEquals(78.75, $byTitle['الزبائن']['rows'][0]['lyd']);
        $this->assertEquals(78.75, $byTitle['الزبائن']['lyd_total']);
        $this->assertSame('LYD — دينار ليبي', $byTitle['المكاتب الداخلية']['rows'][0]['currency']);
        $this->assertEquals(1.0, $byTitle['المكاتب الداخلية']['rows'][0]['price']);
        $this->assertEquals(10.0, $byTitle['المكاتب الداخلية']['lyd_total']);
        $this->assertEquals(189.75, BalanceReport::capital($sections));

        $totals = collect(BalanceReport::totals($sections))->keyBy('currency_id');
        $this->assertEquals(140.0, $totals[$lyd->id]['opening']);
        $this->assertEquals(90.0, $totals[$lyd->id]['current']);
        $this->assertEquals(-10.0, $totals[$usd->id]['opening']);
        $this->assertEquals(19.0, $totals[$usd->id]['current']);

        $zeroCustomer = new Customer;
        $zeroCustomer->forceFill(['name' => 'رصيد صفر', 'is_general' => false])->save();
        $zeroBalance = CustomerBalance::query()->create([
            'customer_id' => $zeroCustomer->id,
            'currency_id' => $usd->id,
            'opening_balance' => 7,
        ]);
        $zeroBalance->current_balance = '0.000';
        $zeroBalance->save();

        $shown = collect(BalanceReport::sections(true))->firstWhere('title', 'الزبائن');
        $hidden = collect(BalanceReport::sections())->firstWhere('title', 'الزبائن');
        $this->assertTrue(collect($shown['rows'])->contains(fn (array $row): bool => $row['name'] === 'رصيد صفر' && $row['opening'] === 7.0));
        $this->assertFalse(collect($hidden['rows'])->contains(fn (array $row): bool => $row['name'] === 'رصيد صفر'));
        $this->assertEquals(78.75, $hidden['lyd_total']);
        $this->assertEquals(-3.0, collect(BalanceReport::totals(BalanceReport::sections(true)))->firstWhere('currency_id', $usd->id)['opening']);
        $this->assertEquals(-10.0, collect(BalanceReport::totals(BalanceReport::sections()))->firstWhere('currency_id', $usd->id)['opening']);

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);

        $this->actingAs($admin)
            ->get('/admin/balance-report')
            ->assertOk()
            ->assertSee('تقرير الأرصدة')
            ->assertSee('الخزينة')
            ->assertSee('سالم')
            ->assertSee('140.000')
            ->assertSee('-10.000')
            ->assertSee('السعر')
            ->assertSee('المقابل بالدينار')
            ->assertSee('رأس المال')
            ->assertSee('189.750')
            ->assertSee('تصدير PDF')
            ->assertSee('إظهار الأرصدة الصفرية')
            ->assertDontSee('رصيد صفر')
            ->assertDontSee('عهدة أحمد');

        Livewire::actingAs($admin)
            ->test(BalanceReportPage::class)
            ->assertDontSee('رصيد صفر')
            ->set('includeZeroBalances', true)
            ->assertSee('رصيد صفر')
            ->assertSee('سالم')
            ->assertSee('189.750');

        $pdf = BalanceReportPdf::binary();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(2000, strlen($pdf));

        $this->actingAs($cashier)
            ->get('/admin/balance-report')
            ->assertForbidden();

        $this->assertFalse(BalanceReportPage::canAccess());
    }
}
