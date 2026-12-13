<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\UserRole;
use App\Filament\Pages\CashierVaultBalancesReport as CashierVaultBalancesReportPage;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\User;
use App\Services\CashierVaultBalancesReport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CashierVaultBalancesReportTest extends TestCase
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
    }

    public function test_manager_sees_current_cashier_vault_balances_for_own_branch_only(): void
    {
        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Multiple,
            'opening_phase' => false,
        ]);

        $home = Branch::query()->create(['name' => 'الفرع الرئيسي', 'is_active' => true]);
        $other = Branch::query()->create(['name' => 'فرع آخر', 'is_active' => true]);
        $lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار', 'is_active' => true]);
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'دولار', 'is_active' => true]);

        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'branch_id' => $home->id,
            'name' => 'المدير',
        ]);
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'branch_id' => $home->id,
            'name' => 'رجب',
        ]);
        $otherCashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'branch_id' => $other->id,
            'name' => 'صراف الفرع الآخر',
        ]);

        $vault = CashierVault::query()->create([
            'branch_id' => $home->id,
            'user_id' => $cashier->id,
            'name' => 'عهدة رجب',
            'is_active' => true,
        ]);
        $this->putBalance($vault, $lyd, 1500.5);
        $this->putBalance($vault, $usd, 220);

        $foreignVault = CashierVault::query()->create([
            'branch_id' => $other->id,
            'user_id' => $otherCashier->id,
            'name' => 'عهدة الفرع الآخر',
            'is_active' => true,
        ]);
        $this->putBalance($foreignVault, $lyd, 999);

        $report = CashierVaultBalancesReport::present($manager);

        $this->assertSame('الفرع الرئيسي', $report['branch']['name']);
        $this->assertCount(1, $report['rows']);
        $this->assertSame('رجب', $report['rows'][0]['cashier_name']);
        $this->assertSame('عهدة رجب', $report['rows'][0]['vault_name']);
        $this->assertEqualsWithDelta(1500.5, $report['rows'][0]['balances'][$lyd->id], 0.001);
        $this->assertEqualsWithDelta(220, $report['rows'][0]['balances'][$usd->id], 0.001);
        $this->assertEqualsWithDelta(1500.5, $report['totals'][$lyd->id], 0.001);
        $this->assertEqualsWithDelta(220, $report['totals'][$usd->id], 0.001);

        $this->actingAs($manager)
            ->get('/admin/cashier-vault-balances-report')
            ->assertOk()
            ->assertSee('أرصدة خزائن الصرافين')
            ->assertSee('رجب')
            ->assertSee('عهدة رجب')
            ->assertSee('1,500.500')
            ->assertSee('220.000')
            ->assertSee('الفرع الرئيسي')
            ->assertSee('لحظة العرض')
            ->assertDontSee('صراف الفرع الآخر')
            ->assertDontSee('عهدة الفرع الآخر');

        Livewire::actingAs($manager)
            ->test(CashierVaultBalancesReportPage::class)
            ->assertSuccessful()
            ->assertSee('1,500.500')
            ->assertSee('رجب')
            ->callAction('refresh')
            ->assertSee('لحظة العرض');

        $this->actingAs($cashier)
            ->get('/admin/cashier-vault-balances-report')
            ->assertForbidden();

        $this->assertFalse(CashierVaultBalancesReportPage::canAccess());

        $this->actingAs($manager);
        $eur = Currency::withoutEvents(fn (): Currency => Currency::query()->create([
            'code' => 'EUR',
            'name' => 'يورو',
            'is_active' => true,
        ]));
        $this->putBalance($vault, $eur, 50);
        $filtered = CashierVaultBalancesReport::present($manager, currencyCodes: ['LYD', 'USD']);
        $this->assertSame(['LYD', 'USD'], array_column($filtered['currencies'], 'code'));
        $this->assertArrayNotHasKey($eur->id, $filtered['rows'][0]['balances']);
    }

    private function putBalance(CashierVault $vault, Currency $currency, float $amount): void
    {
        $balance = new CashierVaultBalance;
        $balance->cashier_vault_id = $vault->id;
        $balance->currency_id = $currency->id;
        $balance->current_balance = $amount;
        $balance->save();
    }
}
