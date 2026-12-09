<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\DailyMovementActor;
use App\Enums\DailyMovementKind;
use App\Enums\DailyMovementPrefix;
use App\Enums\DealPayment;
use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Enums\WorkDayStatus;
use App\Filament\Resources\ExchangeDeals\Pages\ListExchangeDeals;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\CustodyHandover;
use App\Models\CustodyHandoverLine;
use App\Models\Customer;
use App\Models\DailyMovement;
use App\Models\DailyMovementCounter;
use App\Models\ExchangeDeal;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkDay;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CashierSellScreenMovementsTest extends TestCase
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
        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at');
            $table->timestamps();
        });
        Schema::create('custody_handovers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->string('type', 16);
            $table->unsignedBigInteger('cashier_vault_id');
            $table->unsignedBigInteger('main_vault_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->unsignedBigInteger('source_handover_id')->nullable();
            $table->timestamps();
        });
        Schema::create('custody_handover_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('custody_handover_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('amount', 18, 3);
            $table->decimal('expected_amount', 18, 3)->nullable();
            $table->decimal('variance_amount', 18, 3)->nullable();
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
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('exchange_deals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->string('type', 16);
            $table->string('payment', 16)->default('cash');
            $table->unsignedBigInteger('cashier_vault_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('currency_id');
            $table->decimal('quantity', 18, 3);
            $table->decimal('rate', 18, 6);
            $table->decimal('lyd_amount', 18, 3);
            $table->decimal('paid_amount', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->decimal('profit', 18, 3)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('status', 16)->default('posted');
            $table->timestamps();
        });
        $this->createDailyMovementTables();
    }

    public function test_the_cashier_sell_screen_lists_the_custody_handover_with_the_deals(): void
    {
        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => false,
        ]);
        $branch = Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'دولار', 'is_active' => true]);
        $customer = new Customer;
        $customer->forceFill(['name' => 'سالم', 'is_general' => false])->save();
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'name' => 'الصراف',
        ]);
        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);
        $vault = CashierVault::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $cashier->id,
            'name' => 'عهدة الصراف',
            'is_active' => true,
        ]);
        $day = WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);
        $handover = CustodyHandover::query()->create([
            'work_day_id' => $day->id,
            'type' => 'issue',
            'cashier_vault_id' => $vault->id,
            'user_id' => $cashier->id,
            'user_name' => $cashier->name,
        ]);
        CustodyHandoverLine::query()->create([
            'custody_handover_id' => $handover->id,
            'currency_id' => $usd->id,
            'amount' => 40,
        ]);
        DailyMovement::query()->create([
            'work_day_id' => $day->id,
            'actor_type' => DailyMovementActor::Cashier,
            'user_id' => $cashier->id,
            'user_name' => $cashier->name,
            'cashier_vault_id' => $vault->id,
            'prefix' => DailyMovementPrefix::Cashier,
            'sequence' => 1,
            'serial' => 'C1',
            'kind' => DailyMovementKind::CustodyIssue,
            'title' => 'تسليم عهدة — USD 40.000',
            'movable_type' => $handover->getMorphClass(),
            'movable_id' => $handover->id,
        ]);
        $deal = ExchangeDeal::query()->create([
            'work_day_id' => $day->id,
            'type' => TradeSide::Sell,
            'payment' => DealPayment::Cash,
            'cashier_vault_id' => $vault->id,
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'quantity' => 10,
            'rate' => 5.5,
            'lyd_amount' => 55,
            'paid_amount' => 55,
            'status' => DealStatus::Posted,
            'user_id' => $cashier->id,
            'user_name' => $cashier->name,
        ]);
        DailyMovement::query()->create([
            'work_day_id' => $day->id,
            'actor_type' => DailyMovementActor::Cashier,
            'user_id' => $cashier->id,
            'user_name' => $cashier->name,
            'cashier_vault_id' => $vault->id,
            'prefix' => DailyMovementPrefix::Cashier,
            'sequence' => 2,
            'serial' => 'C2',
            'kind' => DailyMovementKind::ExchangeDeal,
            'title' => 'بيع USD 10.000',
            'amount' => 55,
            'movable_type' => $deal->getMorphClass(),
            'movable_id' => $deal->id,
        ]);

        $this->actingAs($cashier);

        DailyMovementCounter::query()->create([
            'work_day_id' => $day->id,
            'user_id' => $cashier->id,
            'prefix' => DailyMovementPrefix::Cashier,
            'last_sequence' => 2,
        ]);

        Voucher::query()->create([
            'type' => VoucherType::Receipt,
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'amount' => 4,
            'rate' => 5,
            'voucher_date' => now()->toDateString(),
        ]);
        Voucher::query()->create([
            'type' => VoucherType::Payment,
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'amount' => 2,
            'rate' => 5,
            'voucher_date' => now()->toDateString(),
        ]);

        Livewire::test(ListExchangeDeals::class)
            ->assertSee('C1')
            ->assertSee('تسليم عهدة')
            ->assertSee('C2')
            ->assertSee('سالم')
            ->assertSee('USD 40.000')
            ->assertSee('إيصال قبض')
            ->assertSee('إيصال دفع')
            ->assertSee('4.000')
            ->assertSee('2.000');

        Livewire::actingAs($manager)
            ->test(ListExchangeDeals::class)
            ->assertSee('سالم')
            ->assertDontSee('تسليم عهدة');
    }
}
