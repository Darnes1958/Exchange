<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\DailyMovementKind;
use App\Enums\DailyMovementPrefix;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Enums\WorkDayStatus;
use App\Filament\Resources\DailyMovements\Pages\ListDailyMovements;
use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\DailyMovement;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkDay;
use Filament\Notifications\Notification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class VoucherVaultTest extends TestCase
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
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_general')->default(false);
            $table->timestamps();
        });
        Schema::create('customer_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
        });
        Schema::create('main_vaults', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('main_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('main_vault_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });
        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('user_id')->unique();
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
        Schema::create('vouchers', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 16);
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('amount', 18, 3);
            $table->decimal('rate', 18, 6)->default(1);
            $table->decimal('lyd_amount', 18, 3)->default(0);
            $table->date('voucher_date');
            $table->unsignedBigInteger('exchange_deal_id')->nullable();
            $table->unsignedBigInteger('cashier_vault_id')->nullable();
            $table->unsignedBigInteger('main_vault_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at');
            $table->timestamps();
        });
        $this->createDailyMovementTables();
    }

    public function test_a_manual_voucher_moves_the_actor_vault_and_appears_in_the_daily_journal(): void
    {
        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => false,
        ]);
        $branch = Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        $lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'دولار', 'is_active' => true]);
        $customer = new Customer;
        $customer->forceFill(['name' => 'سالم', 'is_general' => false])->save();
        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'name' => 'المدير',
        ]);
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'name' => 'الصراف',
        ]);
        $main = MainVault::query()->create([
            'branch_id' => $branch->id,
            'name' => 'الخزينة',
            'is_active' => true,
        ]);
        $mainLyd = MainVaultBalance::query()->create([
            'main_vault_id' => $main->id,
            'currency_id' => $lyd->id,
            'opening_balance' => 0,
        ]);
        $mainLyd->setCurrentBalance(100);
        $mainLyd->save();
        $cashierVault = CashierVault::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'name' => 'عهدة الصراف',
            'is_active' => true,
        ]);
        $held = new CashierVaultBalance;
        $held->cashier_vault_id = $cashierVault->id;
        $held->currency_id = $lyd->id;
        $held->current_balance = '20.000';
        $held->save();
        WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);

        $this->actingAs($cashier);
        $receipt = Voucher::query()->create([
            'type' => VoucherType::Receipt,
            'customer_id' => $customer->id,
            'amount' => 10,
            'voucher_date' => now()->toDateString(),
        ]);

        $this->assertSame($cashierVault->id, (int) $receipt->cashier_vault_id);
        $this->assertSame($lyd->id, (int) $receipt->currency_id);
        $this->assertEquals(30.0, $this->cashierUsd($cashierVault->id, $lyd->id));

        try {
            $receipt->fill(['amount' => 4])->save();
            $this->fail('لا يمكن تعديل إيصال الصراف.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertEquals(30.0, $this->cashierUsd($cashierVault->id, $lyd->id));

        try {
            Voucher::query()->create([
                'type' => VoucherType::Payment,
                'customer_id' => $customer->id,
                'amount' => 100,
                'voucher_date' => now()->toDateString(),
            ]);
            $this->fail('الدفع الذي يتجاوز الرصيد يجب أن يُرفض.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertEquals(30.0, $this->cashierUsd($cashierVault->id, $lyd->id));
        $receipt->cancel($cashier);
        $this->assertEquals(20.0, $this->cashierUsd($cashierVault->id, $lyd->id));
        $this->assertTrue($receipt->isCancelled());
        $this->assertTrue($receipt->dailyMovements()->where('kind', 'voucher_cancel')->exists());

        $linked = Voucher::query()->create([
            'type' => VoucherType::Receipt,
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'amount' => 7,
            'rate' => 5,
            'exchange_deal_id' => 99,
            'voucher_date' => now()->toDateString(),
        ]);
        $this->assertEquals(20.0, $this->cashierUsd($cashierVault->id, $lyd->id));
        $this->assertNull($linked->cashier_vault_id);

        $this->actingAs($manager);
        $managerReceipt = Voucher::query()->create([
            'type' => VoucherType::Receipt,
            'customer_id' => $customer->id,
            'currency_id' => $lyd->id,
            'amount' => 15,
            'rate' => 1,
            'voucher_date' => now()->toDateString(),
        ]);
        Voucher::query()->create([
            'type' => VoucherType::Payment,
            'customer_id' => $customer->id,
            'currency_id' => $lyd->id,
            'amount' => 40,
            'rate' => 1,
            'voucher_date' => now()->toDateString(),
        ]);

        $this->assertSame($main->id, (int) $managerReceipt->main_vault_id);
        $this->assertEquals(75.0, $this->mainLyd($main->id, $lyd->id));
        $this->assertTrue(DailyMovement::query()->where('kind', DailyMovementKind::VoucherReceipt)->where('prefix', DailyMovementPrefix::Cashier)->exists());
        $this->assertTrue(DailyMovement::query()->where('kind', DailyMovementKind::VoucherPayment)->where('prefix', DailyMovementPrefix::Manager)->exists());

        Livewire::actingAs($manager)
            ->test(ListDailyMovements::class)
            ->assertOk()
            ->assertSee('إيصال قبض')
            ->assertSee('إيصال دفع');
    }

    public function test_an_insufficient_main_vault_payment_shows_the_reason(): void
    {
        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => false,
        ]);
        $branch = Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        $lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $customer = new Customer;
        $customer->forceFill(['name' => 'سالم', 'is_general' => false])->save();
        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'name' => 'المدير',
        ]);
        $main = MainVault::query()->create([
            'branch_id' => $branch->id,
            'name' => 'الخزينة',
            'is_active' => true,
        ]);
        $mainLyd = MainVaultBalance::query()->create([
            'main_vault_id' => $main->id,
            'currency_id' => $lyd->id,
            'opening_balance' => 0,
        ]);
        $mainLyd->setCurrentBalance(10);
        $mainLyd->save();
        WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);

        Livewire::actingAs($manager)
            ->test(CreateVoucher::class)
            ->fillForm([
                'type' => VoucherType::Payment->value,
                'customer_id' => $customer->id,
                'amount' => 25,
                'voucher_date' => now()->toDateString(),
            ])
            ->call('create')
            ->assertHasErrors(['data.amount']);

        Notification::assertNotified('رصيد الخزينة الرئيسية من LYD هو 10.000 ولا يكفي لخصم 25.000.');
        $this->assertSame(0, Voucher::query()->count());
        $this->assertEquals(10.0, $this->mainLyd($main->id, $lyd->id));
    }

    private function cashierUsd(int $vaultId, int $currencyId): float
    {
        return (float) CashierVaultBalance::query()
            ->where('cashier_vault_id', $vaultId)
            ->where('currency_id', $currencyId)
            ->value('current_balance');
    }

    private function mainLyd(int $vaultId, int $currencyId): float
    {
        return (float) MainVaultBalance::query()
            ->where('main_vault_id', $vaultId)
            ->where('currency_id', $currencyId)
            ->value('current_balance');
    }
}
