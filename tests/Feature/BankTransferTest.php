<?php

namespace Tests\Feature;

use App\Enums\BankTransferMethod;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Filament\Resources\BankTransfers\Pages\CreateBankTransfer;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankTransfer;
use App\Models\Currency;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\BankTransferService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class BankTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Currency $lyd;

    private BankAccount $from;

    private BankAccount $to;

    private BankAccount $other;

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
        Schema::create('bank_transfers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('from_bank_account_id');
            $table->unsignedBigInteger('to_bank_account_id');
            $table->unsignedBigInteger('currency_id');
            $table->date('transfer_date');
            $table->decimal('amount', 18, 3);
            $table->string('method', 16);
            $table->string('check_number', 50)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
            $table->unique(['from_bank_account_id', 'check_number']);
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
        $this->from = $this->account($branch, '100');
        $this->to = $this->account($branch, '200');
        $this->other = $this->account($branch, '300');
        $this->balance($this->from, 1000);
        $this->balance($this->other, 100);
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

    public function test_an_electronic_transfer_moves_the_amount_between_accounts(): void
    {
        $transfer = $this->transfer($this->from, $this->to, BankTransferMethod::Electronic, 250);

        $this->assertSame(BankTransferMethod::Electronic, $transfer->method);
        $this->assertNull($transfer->check_number);
        $this->assertEqualsWithDelta(750, $this->current($this->from), 0.001);
        $this->assertEqualsWithDelta(250, $this->current($this->to), 0.001);
        $this->assertSame(['LYD'], $transfer->dailyMovement?->currencyCodes());
        $this->assertSame('M1', $transfer->dailyMovement?->serial);
    }

    public function test_a_check_number_is_optional_and_unique_for_the_source_account(): void
    {
        $blank = $this->transfer($this->from, $this->to, BankTransferMethod::Check, 10, '  ');
        $this->assertNull($blank->check_number);

        $this->transfer($this->from, $this->to, BankTransferMethod::Check, 20, '55');

        try {
            $this->transfer($this->from, $this->other, BankTransferMethod::Check, 5, '55');
            $this->fail('توقع رفض تكرار رقم الصك على نفس الحساب.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('check_number', $exception->errors());
        }

        $other = $this->transfer($this->other, $this->to, BankTransferMethod::Check, 5, '55');
        $this->assertSame('55', $other->check_number);

        $electronic = $this->transfer($this->from, $this->to, BankTransferMethod::Electronic, 5, '99');
        $this->assertNull($electronic->check_number);
    }

    public function test_a_transfer_cannot_exceed_the_balance_or_use_the_same_account(): void
    {
        try {
            $this->transfer($this->from, $this->to, BankTransferMethod::Electronic, 5000);
            $this->fail('توقع رفض تجاوز الرصيد.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertEqualsWithDelta(1000, $this->current($this->from), 0.001);

        try {
            $this->transfer($this->from, $this->from, BankTransferMethod::Electronic, 10);
            $this->fail('توقع رفض التحويل إلى نفس الحساب.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('to_bank_account_id', $exception->errors());
        }
    }

    public function test_the_screen_offers_a_check_or_an_electronic_transfer(): void
    {
        Livewire::test(CreateBankTransfer::class)
            ->assertSuccessful()
            ->assertSee('تحويل إلكتروني')
            ->assertSee('صك')
            ->fillForm(['method' => BankTransferMethod::Check->value])
            ->assertSee('رقم الصك');
    }

    private function transfer(BankAccount $from, BankAccount $to, BankTransferMethod $method, float $amount, ?string $checkNumber = null): BankTransfer
    {
        return BankTransferService::post([
            'from_bank_account_id' => $from->id,
            'to_bank_account_id' => $to->id,
            'currency_id' => $this->lyd->id,
            'transfer_date' => now()->toDateString(),
            'amount' => $amount,
            'method' => $method->value,
            'check_number' => $checkNumber,
        ], $this->manager);
    }

    private function account(LocalBankBranch $branch, string $number): BankAccount
    {
        return BankAccount::query()->create([
            'local_bank_branch_id' => $branch->id,
            'account_number' => $number,
            'type' => 'local',
            'is_active' => true,
        ]);
    }

    private function balance(BankAccount $account, float $amount): void
    {
        BankAccountBalance::query()->create([
            'bank_account_id' => $account->id,
            'currency_id' => $this->lyd->id,
            'opening_balance' => $amount,
        ]);
    }

    private function current(BankAccount $account): float
    {
        return (float) BankAccountBalance::query()
            ->where('bank_account_id', $account->id)
            ->where('currency_id', $this->lyd->id)
            ->value('current_balance');
    }
}
