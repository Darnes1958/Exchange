<?php

namespace Tests\Feature;

use App\Enums\AtmAssigneeType;
use App\Enums\AtmWithdrawalStatus;
use App\Enums\BranchMode;
use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Models\AtmBankAccount;
use App\Models\AtmBankAccountBalance;
use App\Models\AtmMachine;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\ExternalOffice;
use App\Models\ExternalOfficeBalance;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\AtmWithdrawalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AtmWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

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
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('local_bank_branch_id')->nullable();
            $table->string('account_number');
            $table->string('type', 16)->default('local');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('bank_account_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bank_account_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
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
        Schema::create('external_offices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('country_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('external_office_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('external_office_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
            $table->unique(['external_office_id', 'currency_id']);
        });
        Schema::create('external_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('country_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(100);
            $table->timestamps();
        });
        Schema::create('external_account_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('external_account_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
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
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('external_office_id')->nullable();
            $table->decimal('bank_fee_rate', 9, 3)->default(0);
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
            $table->unsignedBigInteger('external_account_id');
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
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'branch_id' => $branch->id,
            'name' => 'الصراف',
        ]);
        $this->actingAs($this->manager);

        $bankId = \App\Models\LocalBank::query()->create(['name' => 'مصرف', 'is_active' => true])->id;
        $bankBranchId = \App\Models\LocalBankBranch::query()->create([
            'local_bank_id' => $bankId,
            'name' => 'فرع المصرف',
            'is_active' => true,
        ])->id;
        $this->account = AtmBankAccount::query()->create([
            'local_bank_branch_id' => $bankBranchId,
            'account_number' => '123',
            'is_active' => true,
        ]);
        $this->assertSame(3, $this->account->balances()->count());
        $balance = AtmBankAccountBalance::query()
            ->where('atm_bank_account_id', $this->account->id)
            ->where('currency_id', $this->usd->id)
            ->firstOrFail();
        $balance->current_balance = '0.000';
        $balance->save();

        $this->cashierVault = CashierVault::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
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

    public function test_the_withdrawal_credits_the_full_usd_and_tracks_net_profit(): void
    {
        $machine = AtmMachine::query()->create([
            'name' => 'ماكينة 1',
            'atm_bank_account_id' => $this->account->id,
            'branch_id' => Branch::query()->value('id'),
            'bank_fee_rate' => 3,
            'is_active' => true,
        ]);

        $withdrawal = AtmWithdrawalService::postWithdrawal([
            'atm_machine_id' => $machine->id,
            'lyd_amount' => 5000,
            'rate' => 5,
            'our_fee_rate' => 7,
            'withdrawal_date' => now()->toDateString(),
        ], $this->manager);

        $this->assertSame(1, (int) $withdrawal->day_number);
        $this->assertSame('سحبة رقم 1', $withdrawal->label());
        $this->assertSame(AtmAssigneeType::Branch, $withdrawal->assignee_type);
        $this->assertStringContainsString('فرعنا', $withdrawal->assigneeLabel());
        $this->assertEqualsWithDelta(1000, (float) $withdrawal->usd_amount, 0.001);
        $this->assertEqualsWithDelta(70, (float) $withdrawal->our_fee_usd, 0.001);
        $this->assertEqualsWithDelta(30, (float) $withdrawal->bank_fee_usd, 0.001);
        $this->assertEqualsWithDelta(930, (float) $withdrawal->net_payable_usd, 0.001);
        $this->assertEqualsWithDelta(40, (float) $withdrawal->profit_usd, 0.001);
        $this->assertEqualsWithDelta(0, (float) $withdrawal->payable_remaining_usd, 0.001);
        $this->assertSame(AtmWithdrawalStatus::Settled, $withdrawal->status);
        $this->assertFalse($withdrawal->settlesByCash());
        $this->assertEqualsWithDelta(970, (float) AtmBankAccountBalance::query()
            ->where('atm_bank_account_id', $this->account->id)
            ->where('currency_id', $this->usd->id)
            ->value('current_balance'), 0.001);
        $this->assertTrue($withdrawal->dailyMovements()->where('kind', DailyMovementKind::AtmWithdrawal->value)->exists()
            || $withdrawal->dailyMovement?->kind === DailyMovementKind::AtmWithdrawal);
        $this->assertStringContainsString('سحبة رقم 1', (string) $withdrawal->dailyMovement?->title);
        $this->assertSame(['USD'], $withdrawal->dailyMovement?->currencyCodes());
        $this->assertNotNull($withdrawal->bankFee);
        $this->assertStringContainsString('عمولة المصرف سحبة رقم 1', (string) $withdrawal->bankFee?->narrative);
        $this->assertTrue($withdrawal->bankFee?->dailyMovements()->where('kind', DailyMovementKind::AtmBankFee->value)->exists()
            || $withdrawal->bankFee?->dailyMovement?->kind === DailyMovementKind::AtmBankFee);
    }

    public function test_office_withdrawal_credits_the_office_balance_without_cash_or_per_op_settlement(): void
    {
        $office = ExternalOffice::query()->create(['name' => 'مكتب دبي', 'is_active' => true]);

        $machine = AtmMachine::query()->create([
            'name' => 'ماكينة مكتب',
            'atm_bank_account_id' => $this->account->id,
            'branch_id' => Branch::query()->value('id'),
            'external_office_id' => $office->id,
            'bank_fee_rate' => 3,
            'is_active' => true,
        ]);

        $withdrawal = AtmWithdrawalService::postWithdrawal([
            'atm_machine_id' => $machine->id,
            'lyd_amount' => 5000,
            'rate' => 5,
            'our_fee_rate' => 7,
        ], $this->manager);

        $this->assertSame(1, (int) $withdrawal->day_number);
        $this->assertSame('سحبة رقم 1', $withdrawal->label());
        $this->assertSame(AtmAssigneeType::ExternalOffice, $withdrawal->assignee_type);
        $this->assertSame(AtmWithdrawalStatus::Settled, $withdrawal->status);
        $this->assertEqualsWithDelta(0, (float) $withdrawal->payable_remaining_usd, 0.001);
        $this->assertEqualsWithDelta(930, (float) $withdrawal->net_payable_usd, 0.001);
        $this->assertSame('مكتب دبي', $withdrawal->assigneeLabel());
        $this->assertFalse($withdrawal->settlesByCash());
        $this->assertEqualsWithDelta(
            930,
            (float) ExternalOfficeBalance::query()
                ->where('external_office_id', $office->id)
                ->where('currency_id', $this->usd->id)
                ->value('balance'),
            0.001,
        );

        $branchMachine = AtmMachine::query()->create([
            'name' => 'ماكينة فرعنا',
            'atm_bank_account_id' => $this->account->id,
            'branch_id' => Branch::query()->value('id'),
            'bank_fee_rate' => 3,
            'is_active' => true,
        ]);

        $second = AtmWithdrawalService::postWithdrawal([
            'atm_machine_id' => $branchMachine->id,
            'lyd_amount' => 1000,
            'rate' => 5,
            'our_fee_rate' => 7,
        ], $this->manager);
        $this->assertSame(2, (int) $second->day_number);
        $this->assertSame('سحبة رقم 2', $second->label());
        $this->assertSame(AtmAssigneeType::Branch, $second->assignee_type);
        $this->assertSame(AtmWithdrawalStatus::Settled, $second->status);
        $this->assertStringContainsString('فرعنا', $second->assigneeLabel());

        try {
            AtmWithdrawalService::deliverCash($withdrawal, [
                'cashier_vault_id' => $this->cashierVault->id,
                'amount_usd' => 100,
            ], $this->manager);
            $this->fail('تسليم الكاش يجب أن يُرفض لسحب المكتب.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount_usd', $exception->errors());
        }
    }

    public function test_branch_withdrawal_stays_in_the_bank_without_cash_delivery(): void
    {
        $branch = Branch::query()->firstOrFail();
        $machine = AtmMachine::query()->create([
            'name' => 'ماكينة فرع',
            'atm_bank_account_id' => $this->account->id,
            'branch_id' => $branch->id,
            'bank_fee_rate' => 3,
            'is_active' => true,
        ]);

        $withdrawal = AtmWithdrawalService::postWithdrawal([
            'atm_machine_id' => $machine->id,
            'lyd_amount' => 5000,
            'rate' => 5,
            'our_fee_rate' => 7,
            'assignee_type' => AtmAssigneeType::Branch,
            'branch_id' => $branch->id,
        ], $this->manager);

        $this->assertSame(AtmWithdrawalStatus::Settled, $withdrawal->status);
        $this->assertEqualsWithDelta(0, (float) $withdrawal->payable_remaining_usd, 0.001);
        $this->assertStringContainsString('فرعنا', $withdrawal->assigneeLabel());
        $this->assertFalse($withdrawal->settlesByCash());
        $this->assertEqualsWithDelta(970, (float) AtmBankAccountBalance::query()
            ->where('atm_bank_account_id', $this->account->id)
            ->where('currency_id', $this->usd->id)
            ->value('current_balance'), 0.001);
        $this->assertNotNull($withdrawal->bankFee);

        try {
            AtmWithdrawalService::deliverCash($withdrawal, [
                'cashier_vault_id' => $this->cashierVault->id,
                'amount_usd' => 100,
            ], $this->manager);
            $this->fail('تسليم الكاش يجب أن يُرفض لسحب الفرع.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount_usd', $exception->errors());
        }
    }

    public function test_cashier_and_manager_cannot_use_machines_outside_their_branch(): void
    {
        $home = Branch::query()->firstOrFail();
        $other = Branch::query()->create(['name' => 'فرع آخر', 'is_active' => true]);
        $cashier = User::query()->where('role', UserRole::Cashier)->firstOrFail();
        $generalManager = User::withoutEvents(fn (): User => User::factory()->create([
            'role' => UserRole::SupperAdmin,
            'company' => 'sqlite',
            'name' => 'المدير العام',
        ]));

        $this->actingAs($generalManager);

        $foreignMachine = AtmMachine::query()->create([
            'name' => 'ماكينة فرع آخر',
            'atm_bank_account_id' => $this->account->id,
            'branch_id' => $other->id,
            'bank_fee_rate' => 3,
            'is_active' => true,
        ]);

        $this->assertSame((int) $other->id, (int) $foreignMachine->branch_id);

        try {
            AtmWithdrawalService::postWithdrawal([
                'atm_machine_id' => $foreignMachine->id,
                'lyd_amount' => 1000,
                'rate' => 5,
                'our_fee_rate' => 7,
            ], $cashier);
            $this->fail('الصراف لا يستخدم ماكينة خارج فرعه.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('atm_machine_id', $exception->errors());
        }

        try {
            AtmWithdrawalService::postWithdrawal([
                'atm_machine_id' => $foreignMachine->id,
                'lyd_amount' => 1000,
                'rate' => 5,
                'our_fee_rate' => 7,
            ], $this->manager);
            $this->fail('المدير لا يستخدم ماكينة خارج فرعه.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('atm_machine_id', $exception->errors());
        }

        $this->assertTrue(
            AtmMachine::query()->accessibleTo($this->manager)->whereKey($foreignMachine->id)->doesntExist()
        );
        $this->assertTrue(
            AtmMachine::query()->accessibleTo($cashier)->whereKey($foreignMachine->id)->doesntExist()
        );

        $this->actingAs($this->manager);

        $homeMachine = AtmMachine::query()->create([
            'name' => 'ماكينة الفرع',
            'atm_bank_account_id' => $this->account->id,
            'branch_id' => $home->id,
            'bank_fee_rate' => 3,
            'is_active' => true,
        ]);

        $this->assertSame((int) $home->id, (int) $homeMachine->branch_id);
        $this->assertTrue(
            AtmMachine::query()->accessibleTo($cashier)->whereKey($homeMachine->id)->exists()
        );

        $this->actingAs($generalManager);
        $foreignMachine->branch_id = $home->id;
        $foreignMachine->save();
        $this->assertSame((int) $home->id, (int) $foreignMachine->fresh()->branch_id);

        $this->actingAs($this->manager);

        try {
            $foreignMachine->branch_id = $other->id;
            $foreignMachine->save();
            $this->fail('المدير لا ينقل الماكينة لفرع آخر.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('branch_id', $exception->errors());
        }
    }
}
