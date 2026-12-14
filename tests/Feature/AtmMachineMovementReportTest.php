<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Filament\Pages\AtmMachineMovementReport as AtmMachineMovementReportPage;
use App\Models\AtmBankAccount;
use App\Models\AtmBankAccountBalance;
use App\Models\AtmMachine;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\AtmMachineMovementReport;
use App\Services\AtmWithdrawalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AtmMachineMovementReportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $cashier;

    private Currency $usd;

    private AtmBankAccount $account;

    private CashierVault $cashierVault;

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
        Schema::create('local_banks', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('local_bank_branches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('local_bank_id');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('cashier_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('cashier_vault_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
        });
        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at')->nullable();
            $table->timestamps();
        });
        Schema::create('daily_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->string('serial', 32);
            $table->unsignedInteger('sequence');
            $table->string('prefix', 8);
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('kind', 40);
            $table->string('title');
            $table->decimal('amount', 18, 3)->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('cashier_vault_id')->nullable();
            $table->nullableMorphs('movable');
            $table->timestamps();
        });
        Schema::create('daily_movement_counters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->unsignedBigInteger('user_id');
            $table->string('prefix', 8);
            $table->unsignedInteger('last_sequence')->default(0);
            $table->timestamps();
            $table->unique(['work_day_id', 'user_id', 'prefix']);
        });
        Schema::create('atm_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('local_bank_branch_id');
            $table->string('name')->nullable();
            $table->string('account_number');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('atm_bank_account_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('atm_bank_account_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
            $table->unique(['atm_bank_account_id', 'currency_id'], 'atm_bank_account_balances_account_currency_unique');
        });
        Schema::create('atm_machines', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('atm_bank_account_id');
            $table->unsignedBigInteger('atm_external_account_id')->nullable()->unique();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('external_office_id')->nullable();
            $table->decimal('bank_fee_rate', 9, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('atm_withdrawals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->unsignedInteger('day_number');
            $table->unsignedBigInteger('atm_machine_id');
            $table->unsignedBigInteger('atm_bank_account_id');
            $table->date('withdrawal_date');
            $table->unique(['work_day_id', 'day_number']);
            $table->decimal('lyd_amount', 18, 3);
            $table->decimal('rate', 18, 6);
            $table->decimal('usd_amount', 18, 3);
            $table->decimal('our_fee_rate', 9, 3);
            $table->decimal('bank_fee_rate', 9, 3);
            $table->decimal('our_fee_usd', 18, 3);
            $table->decimal('bank_fee_usd', 18, 3);
            $table->decimal('net_payable_usd', 18, 3);
            $table->decimal('profit_usd', 18, 3);
            $table->decimal('payable_remaining_usd', 18, 3);
            $table->string('assignee_type', 32);
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('external_office_id')->nullable();
            $table->string('status', 16)->default('open');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('atm_cash_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('atm_withdrawal_id');
            $table->unsignedBigInteger('work_day_id');
            $table->unsignedBigInteger('cashier_vault_id');
            $table->decimal('amount_usd', 18, 3);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('atm_office_settlements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('atm_withdrawal_id');
            $table->unsignedBigInteger('work_day_id');
            $table->unsignedBigInteger('external_office_id');
            $table->unsignedBigInteger('atm_external_account_id')->nullable();
            $table->decimal('amount_usd', 18, 3);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('atm_bank_fees', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('atm_withdrawal_id');
            $table->unsignedBigInteger('work_day_id');
            $table->unsignedBigInteger('atm_bank_account_id');
            $table->date('fee_date');
            $table->decimal('amount_usd', 18, 3);
            $table->string('narrative');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });

        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => false,
        ]);
        $branch = Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        Currency::query()->create(['code' => 'LYD', 'name' => 'دينار', 'is_active' => true]);
        $this->usd = Currency::query()->create(['code' => 'USD', 'name' => 'دولار', 'is_active' => true]);
        Currency::query()->create(['code' => 'EUR', 'name' => 'يورو', 'is_active' => true]);
        $this->manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'branch_id' => $branch->id,
            'name' => 'المدير',
        ]);
        $this->cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'branch_id' => $branch->id,
            'name' => 'الصراف',
        ]);
        $this->actingAs($this->manager);

        $bankId = LocalBank::query()->create(['name' => 'مصرف', 'is_active' => true])->id;
        $bankBranchId = LocalBankBranch::query()->create([
            'local_bank_id' => $bankId,
            'name' => 'فرع المصرف',
            'is_active' => true,
        ])->id;
        $this->account = AtmBankAccount::query()->create([
            'local_bank_branch_id' => $bankBranchId,
            'account_number' => '123',
            'is_active' => true,
        ]);
        AtmBankAccountBalance::query()
            ->where('atm_bank_account_id', $this->account->id)
            ->where('currency_id', $this->usd->id)
            ->update(['current_balance' => 0]);

        $this->cashierVault = CashierVault::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $this->cashier->id,
            'name' => 'خزينة الصراف',
            'is_active' => true,
        ]);
        $vaultBalance = new CashierVaultBalance;
        $vaultBalance->cashier_vault_id = $this->cashierVault->id;
        $vaultBalance->currency_id = $this->usd->id;
        $vaultBalance->current_balance = '2000.000';
        $vaultBalance->save();

        WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);
    }

    public function test_report_shows_withdrawal_credit_and_cash_debit_with_running_balance(): void
    {
        $machine = AtmMachine::query()->create([
            'name' => 'ماكينة التقرير',
            'atm_bank_account_id' => $this->account->id,
            'branch_id' => Branch::query()->value('id'),
            'bank_fee_rate' => 3,
            'is_active' => true,
        ]);

        AtmWithdrawalService::postWithdrawal([
            'atm_machine_id' => $machine->id,
            'lyd_amount' => 5000,
            'rate' => 5,
            'our_fee_rate' => 7,
        ], $this->manager);

        $this->actingAs($this->cashier);
        AtmWithdrawalService::payCashFromMachine([
            'atm_machine_id' => $machine->id,
            'amount_usd' => 100,
        ], $this->cashier);

        $this->actingAs($this->manager);
        $report = AtmMachineMovementReport::make((int) $machine->id, null, null, $this->manager);

        $this->assertNotNull($report);
        $this->assertSame('ماكينة التقرير', $report['machine']);
        $this->assertCount(3, $report['rows']);

        $this->assertSame('سحب', $report['rows'][0]['kind']);
        $this->assertStringContainsString('بما يعادل 5,000.000 د.ل', $report['rows'][0]['title']);
        $this->assertEqualsWithDelta(1000, $report['rows'][0]['inbound'], 0.001);
        $this->assertEqualsWithDelta(1000, $report['rows'][0]['balance'], 0.001);

        $this->assertSame('عمولة', $report['rows'][1]['kind']);
        $this->assertStringContainsString('مصروفات عمولة سحب 7.000%', $report['rows'][1]['title']);
        $this->assertStringContainsString('بسعر صرف 5.0000 د.ل', $report['rows'][1]['title']);
        $this->assertEqualsWithDelta(70, $report['rows'][1]['outbound'], 0.001);
        $this->assertEqualsWithDelta(930, $report['rows'][1]['balance'], 0.001);

        $this->assertSame('دفع كاش', $report['rows'][2]['kind']);
        $this->assertEqualsWithDelta(100, $report['rows'][2]['outbound'], 0.001);
        $this->assertEqualsWithDelta(830, $report['rows'][2]['balance'], 0.001);
        $this->assertEqualsWithDelta(830, $report['closing'], 0.001);
        $this->assertEqualsWithDelta(830, $report['stored'], 0.001);
    }

    public function test_manager_and_cashier_can_open_report_page(): void
    {
        $this->actingAs($this->manager);
        $this->assertTrue(AtmMachineMovementReportPage::canAccess());

        Livewire::actingAs($this->manager)
            ->test(AtmMachineMovementReportPage::class)
            ->assertSuccessful();

        $this->actingAs($this->cashier);
        $this->assertTrue(AtmMachineMovementReportPage::canAccess());

        Livewire::actingAs($this->cashier)
            ->test(AtmMachineMovementReportPage::class)
            ->assertSuccessful();
    }
}
