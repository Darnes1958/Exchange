<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\DealPayment;
use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Filament\Forms\LocalBankAccountSelect;
use App\Filament\Pages\AccountToCash;
use App\Filament\Resources\ExchangeDeals\ExchangeDealResource;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\DailyMovement;
use App\Models\ExchangeDeal;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\AccountToCashService;
use App\Services\ExchangeTradeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AccountToCashTest extends TestCase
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
            $table->string('phone', 30)->nullable();
            $table->boolean('is_general')->default(false);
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
        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at');
            $table->timestamps();
        });
        Schema::create('exchange_deals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->string('type', 16);
            $table->string('payment', 16)->default('cash');
            $table->unsignedBigInteger('cashier_vault_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->decimal('quantity', 18, 3);
            $table->decimal('rate', 18, 6);
            $table->decimal('lyd_amount', 18, 3);
            $table->decimal('paid_amount', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->decimal('profit', 18, 3)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('posted');
            $table->boolean('account_to_cash')->default(false);
            $table->timestamps();
        });
        $this->createDailyMovementTables();
    }

    public function test_cash_requested_by_the_customer_sells_dollars_from_the_bank_and_buys_them_back_for_cash(): void
    {
        $setting = CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => true,
        ]);
        $branch = Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        $lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $usd = Currency::query()->create([
            'code' => 'USD',
            'name' => 'دولار',
            'is_active' => true,
        ]);
        $customer = new Customer;
        $customer->forceFill(['name' => 'عام', 'is_general' => true])->save();
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'name' => 'الصراف',
        ]);
        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);
        $main = MainVault::query()->create([
            'branch_id' => $branch->id,
            'name' => 'الخزينة',
            'is_active' => true,
        ]);
        $mainUsd = MainVaultBalance::query()->create([
            'main_vault_id' => $main->id,
            'currency_id' => $usd->id,
            'opening_balance' => 0,
            'cost_price' => 4.8,
        ]);
        $vault = CashierVault::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'name' => 'عهدة الصراف',
            'is_active' => true,
        ]);
        $this->hold($vault, $usd->id, '150.000');
        $this->hold($vault, $lyd->id, '1000.000');
        $bank = LocalBank::query()->create(['name' => 'مصرف التجارة', 'is_active' => true]);
        $bankBranch = LocalBankBranch::query()->create([
            'local_bank_id' => $bank->id,
            'name' => 'طرابلس',
            'is_active' => true,
        ]);
        $account = new BankAccount;
        $account->local_bank_branch_id = $bankBranch->id;
        $account->account_number = '100200';
        $account->is_active = true;
        $account->save();
        $bankLyd = BankAccountBalance::query()->create([
            'bank_account_id' => $account->id,
            'currency_id' => $lyd->id,
            'opening_balance' => 50,
        ]);
        $bankLyd->current_balance = '50.000';
        $bankLyd->save();
        WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);
        $setting->opening_phase = false;
        $setting->save();

        $this->actingAs($cashier);
        $result = AccountToCashService::execute([
            'customer_id' => $customer->id,
            'bank_account_id' => $account->id,
            'cash_amount' => 600,
            'sell_rate' => 5.1,
            'buy_rate' => 5,
        ], $cashier);

        $this->assertSame('120.000', $result['quantity']);
        $this->assertSame('612.000', $result['bank']);
        $this->assertSame('600.000', $result['cash']);
        $this->assertSame('12.000', $result['spread']);
        $this->assertEquals(150.0, $this->cashierBalance($vault->id, $usd->id));
        $this->assertEquals(400.0, $this->cashierBalance($vault->id, $lyd->id));
        $this->assertEquals(662.0, (float) $bankLyd->fresh()->current_balance);
        $this->assertEquals(4.8, (float) $mainUsd->fresh()->cost_price);
        $this->assertSame(TradeSide::Sell, $result['sell']->type);
        $this->assertSame(DealPayment::Check, $result['sell']->payment);
        $this->assertSame(TradeSide::Buy, $result['buy']->type);
        $this->assertSame(DealPayment::Cash, $result['buy']->payment);
        $this->assertTrue($result['sell']->account_to_cash);
        $this->assertTrue($result['buy']->account_to_cash);
        $this->assertNull($result['buy']->profit);
        $this->assertEquals(12.0, (float) $result['sell']->profit);
        $this->assertEquals(12.0, (float) ExchangeDeal::query()->sum('profit'));
        $this->assertSame(2, DailyMovement::query()->where('title', 'like', '%من حساب إلى كاش%')->count());
        $this->assertFalse(ExchangeDealResource::canRevise($result['sell']));
        $this->assertFalse(ExchangeDealResource::canEdit($result['sell']));
        $this->assertTrue(ExchangeDealResource::canCancel($result['sell']));

        ExchangeTradeService::cancelSale($result['sell'], $cashier);

        $this->assertSame(DealStatus::Cancelled, $result['sell']->fresh()->status);
        $this->assertSame(DealStatus::Cancelled, $result['buy']->fresh()->status);
        $this->assertEquals(150.0, $this->cashierBalance($vault->id, $usd->id));
        $this->assertEquals(1000.0, $this->cashierBalance($vault->id, $lyd->id));
        $this->assertEquals(50.0, (float) $bankLyd->fresh()->current_balance);
        $this->assertSame(2, DailyMovement::query()->where('kind', 'exchange_deal_cancel')->count());
        $this->assertFalse(ExchangeDealResource::canCancel($result['sell']->fresh()));

        try {
            AccountToCashService::execute([
                'customer_id' => $customer->id,
                'bank_account_id' => $account->id,
            'cash_amount' => 900,
            'sell_rate' => 5.1,
            'buy_rate' => 5,
        ], $cashier);
            $this->fail('الدولار المتبقي لا يكفي.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cash_amount', $exception->errors());
        }

        $this->assertEquals(150.0, $this->cashierBalance($vault->id, $usd->id));
        $this->assertEquals(1000.0, $this->cashierBalance($vault->id, $lyd->id));

        Livewire::actingAs($cashier)
            ->test(AccountToCash::class)
            ->assertOk()
            ->assertSee('من حساب إلى كاش')
            ->assertSee('سعر البيع')
            ->assertSee('سعر الشراء');

        $this->actingAs($manager)
            ->get('/admin/account-to-cash')
            ->assertForbidden();
    }

    public function test_the_only_branch_and_the_only_account_are_chosen_automatically(): void
    {
        $bank = LocalBank::query()->create(['name' => 'مصرف الوحدة', 'is_active' => true]);
        $branch = LocalBankBranch::query()->create([
            'local_bank_id' => $bank->id,
            'name' => 'الفرع الوحيد',
            'is_active' => true,
        ]);
        $account = new BankAccount;
        $account->local_bank_branch_id = $branch->id;
        $account->account_number = '555';
        $account->is_active = true;
        $account->save();

        $this->assertSame($branch->id, LocalBankAccountSelect::soleBranchId($bank->id));
        $this->assertSame($account->id, LocalBankAccountSelect::soleAccountId($branch->id));

        LocalBankBranch::query()->create([
            'local_bank_id' => $bank->id,
            'name' => 'فرع آخر',
            'is_active' => true,
        ]);
        $second = new BankAccount;
        $second->local_bank_branch_id = $branch->id;
        $second->account_number = '556';
        $second->is_active = true;
        $second->save();

        $this->assertNull(LocalBankAccountSelect::soleBranchId($bank->id));
        $this->assertNull(LocalBankAccountSelect::soleAccountId($branch->id));
    }

    private function hold(CashierVault $vault, int $currencyId, string $amount): void
    {
        $balance = new CashierVaultBalance;
        $balance->cashier_vault_id = $vault->id;
        $balance->currency_id = $currencyId;
        $balance->current_balance = $amount;
        $balance->save();
    }

    private function cashierBalance(int $vaultId, int $currencyId): float
    {
        return (float) CashierVaultBalance::query()
            ->where('cashier_vault_id', $vaultId)
            ->where('currency_id', $currencyId)
            ->value('current_balance');
    }
}
