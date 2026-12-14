<?php

namespace Tests\Feature;

use App\Enums\BankOperationEffect;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Filament\Resources\BankOperations\BankOperationResource;
use App\Filament\Resources\BankOperations\Pages\CreateBankOperation;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankOperation;
use App\Models\BankOperationType;
use App\Models\Currency;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\BankOperationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class BankOperationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Currency $lyd;

    private BankAccount $account;

    private BankOperationType $deposit;

    private BankOperationType $withdrawal;

    private BankOperationType $commission;

    protected function setUp(): void
    {
        parent::setUp();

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
            $table->unsignedBigInteger('local_bank_branch_id');
            $table->string('name')->nullable();
            $table->string('account_number');
            $table->string('type', 16);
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
        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('opened_by_user_id')->nullable();
            $table->string('opened_by_name')->nullable();
            $table->unsignedBigInteger('closed_by_user_id')->nullable();
            $table->string('closed_by_name')->nullable();
            $table->timestamps();
        });
        Schema::create('bank_operation_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('effect', 8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('bank_operations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bank_account_id');
            $table->unsignedBigInteger('currency_id');
            $table->unsignedBigInteger('bank_operation_type_id');
            $table->date('operation_date');
            $table->decimal('amount', 18, 3);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });
        Schema::create('daily_movement_counters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->unsignedBigInteger('user_id');
            $table->string('prefix', 1);
            $table->unsignedInteger('last_sequence')->default(0);
            $table->timestamps();
        });
        Schema::create('daily_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('user_id');
            $table->string('user_name');
            $table->unsignedBigInteger('cashier_vault_id')->nullable();
            $table->string('prefix', 1);
            $table->unsignedInteger('sequence');
            $table->string('serial', 16);
            $table->string('kind', 40);
            $table->string('title');
            $table->decimal('amount', 18, 3)->nullable();
            $table->string('movable_type');
            $table->unsignedBigInteger('movable_id');
            $table->timestamps();
        });

        $this->lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $bank = LocalBank::query()->create(['name' => 'المصرف', 'is_active' => true]);
        $branch = LocalBankBranch::query()->create(['local_bank_id' => $bank->id, 'name' => 'الفرع', 'is_active' => true]);
        $this->account = BankAccount::query()->create([
            'local_bank_branch_id' => $branch->id,
            'account_number' => '100',
            'type' => 'local',
            'is_active' => true,
        ]);
        BankAccountBalance::query()->create([
            'bank_account_id' => $this->account->id,
            'currency_id' => $this->lyd->id,
            'opening_balance' => 1000,
        ]);
        $this->deposit = $this->type('إيداع', BankOperationEffect::In);
        $this->withdrawal = $this->type('سحب', BankOperationEffect::Out);
        $this->commission = $this->type('عمولة مصرفية', BankOperationEffect::Out);
        $this->manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'name' => 'المدير',
        ]);
        WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
            'opened_by_name' => 'المدير',
        ]);
        $this->actingAs($this->manager);
    }

    public function test_a_deposit_increases_the_balance_and_a_withdrawal_or_commission_decreases_it(): void
    {
        $deposit = $this->operate($this->deposit, 250);
        $this->assertEqualsWithDelta(1250, $this->current(), 0.001);
        $this->assertSame(['LYD'], $deposit->dailyMovement?->currencyCodes());
        $this->assertSame('M1', $deposit->dailyMovement?->serial);

        $this->operate($this->withdrawal, 200);
        $this->operate($this->commission, 50);

        $this->assertEqualsWithDelta(1000, $this->current(), 0.001);
    }

    public function test_a_new_type_can_be_added_and_used_and_an_overdraw_is_refused(): void
    {
        $interest = $this->type('فوائد', BankOperationEffect::In);
        $this->operate($interest, 15);
        $this->assertEqualsWithDelta(1015, $this->current(), 0.001);

        try {
            $this->operate($this->withdrawal, 5000);
            $this->fail('توقع رفض عملية تتجاوز الرصيد.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertEqualsWithDelta(1015, $this->current(), 0.001);
    }

    public function test_the_screen_lists_the_stored_operation_types(): void
    {
        Livewire::test(CreateBankOperation::class)
            ->assertSuccessful()
            ->assertSee('التاريخ')
            ->assertSee('نوع العملية')
            ->assertSee('القيمة');

        $options = array_values(BankOperationResource::typeOptions());

        $this->assertContains('إيداع — يزيد الرصيد', $options);
        $this->assertContains('سحب — ينقص الرصيد', $options);
        $this->assertContains('عمولة مصرفية — ينقص الرصيد', $options);
    }

    private function operate(BankOperationType $type, float $amount): BankOperation
    {
        return BankOperationService::post([
            'bank_account_id' => $this->account->id,
            'currency_id' => $this->lyd->id,
            'bank_operation_type_id' => $type->id,
            'operation_date' => now()->toDateString(),
            'amount' => $amount,
        ], $this->manager);
    }

    private function type(string $name, BankOperationEffect $effect): BankOperationType
    {
        return BankOperationType::query()->create([
            'name' => $name,
            'effect' => $effect,
            'is_active' => true,
        ]);
    }

    private function current(): float
    {
        return (float) BankAccountBalance::query()
            ->where('bank_account_id', $this->account->id)
            ->where('currency_id', $this->lyd->id)
            ->value('current_balance');
    }
}
