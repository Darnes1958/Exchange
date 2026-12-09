<?php

namespace Tests\Feature;

use App\Enums\CustodyMovement;
use App\Enums\DailyMovementActor;
use App\Enums\DailyMovementKind;
use App\Enums\DailyMovementPrefix;
use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Enums\WorkDayStatus;
use App\Filament\Pages\CashierDailyMovement;
use App\Filament\Widgets\CashierVaultBalanceWidget;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\CustodyHandover;
use App\Models\CustodyHandoverLine;
use App\Models\DailyMovement;
use App\Models\ExchangeDeal;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkDay;
use App\Services\CashierDaySummary;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CashierDaySummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_open_day_shows_custody_plus_in_minus_out_and_the_cashiers_movements(): void
    {
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->decimal('buy_cash_rate', 18, 6)->nullable();
            $table->decimal('buy_check_rate', 18, 6)->nullable();
            $table->decimal('sell_cash_rate', 18, 6)->nullable();
            $table->decimal('sell_check_rate', 18, 6)->nullable();
            $table->timestamps();
        });
        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at');
            $table->timestamps();
        });
        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('user_id');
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
        Schema::create('custody_handovers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->string('type', 16);
            $table->unsignedBigInteger('cashier_vault_id');
            $table->unsignedBigInteger('main_vault_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('notes')->nullable();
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
            $table->decimal('paid_amount', 18, 3)->nullable();
            $table->string('status', 16)->default('posted');
            $table->boolean('account_to_cash')->default(false);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });
        Schema::create('vouchers', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 16);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->decimal('amount', 18, 3);
            $table->decimal('rate', 18, 6)->default(1);
            $table->decimal('lyd_amount', 18, 3);
            $table->date('voucher_date')->nullable();
            $table->unsignedBigInteger('exchange_deal_id')->nullable();
            $table->text('notes')->nullable();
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

        $lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'دولار أمريكي', 'is_active' => true]);
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'name' => 'رجب',
        ]);
        $this->actingAs($cashier);
        $day = WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);
        $vault = CashierVault::query()->create([
            'branch_id' => 1,
            'user_id' => $cashier->id,
            'name' => 'عهدة رجب',
            'is_active' => true,
        ]);
        $this->balance($vault, $lyd, 1060);
        $this->balance($vault, $usd, 180);

        $handover = CustodyHandover::query()->create([
            'work_day_id' => $day->id,
            'type' => CustodyMovement::Issue,
            'cashier_vault_id' => $vault->id,
            'user_name' => 'المدير',
        ]);
        CustodyHandoverLine::query()->create(['custody_handover_id' => $handover->id, 'currency_id' => $lyd->id, 'amount' => 1000]);
        CustodyHandoverLine::query()->create(['custody_handover_id' => $handover->id, 'currency_id' => $usd->id, 'amount' => 200]);

        $deal = ExchangeDeal::query()->create([
            'work_day_id' => $day->id,
            'type' => TradeSide::Sell,
            'payment' => 'cash',
            'cashier_vault_id' => $vault->id,
            'customer_id' => 1,
            'currency_id' => $usd->id,
            'quantity' => 20,
            'rate' => 5,
            'lyd_amount' => 100,
            'paid_amount' => 100,
            'status' => DealStatus::Posted,
            'account_to_cash' => false,
            'user_id' => $cashier->id,
            'user_name' => $cashier->name,
        ]);
        $voucher = Voucher::withoutEvents(fn (): Voucher => Voucher::query()->create([
            'type' => VoucherType::Payment,
            'currency_id' => $lyd->id,
            'amount' => 40,
            'rate' => 1,
            'lyd_amount' => 40,
            'voucher_date' => $day->work_date->toDateString(),
        ]));

        DailyMovement::query()->create([
            'work_day_id' => $day->id,
            'actor_type' => DailyMovementActor::Cashier,
            'user_id' => $cashier->id,
            'user_name' => $cashier->name,
            'cashier_vault_id' => $vault->id,
            'prefix' => DailyMovementPrefix::Cashier,
            'sequence' => 1,
            'serial' => 'C1',
            'kind' => DailyMovementKind::ExchangeDeal,
            'title' => 'بيع USD 20.000',
            'amount' => 100,
            'movable_type' => $deal->getMorphClass(),
            'movable_id' => $deal->id,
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
            'kind' => DailyMovementKind::VoucherPayment,
            'title' => 'إيصال دفع',
            'amount' => 40,
            'movable_type' => $voucher->getMorphClass(),
            'movable_id' => $voucher->id,
        ]);

        $summary = CashierDaySummary::present($cashier);
        $lydRow = collect($summary['rows'])->firstWhere('code', 'LYD');
        $usdRow = collect($summary['rows'])->firstWhere('code', 'USD');

        $this->assertEqualsWithDelta(1000, $lydRow['custody'], 0.001);
        $this->assertEqualsWithDelta(100, $lydRow['inbound'], 0.001);
        $this->assertEqualsWithDelta(40, $lydRow['outbound'], 0.001);
        $this->assertEqualsWithDelta(1060, $lydRow['balance'], 0.001);
        $this->assertEqualsWithDelta(200, $usdRow['custody'], 0.001);
        $this->assertEqualsWithDelta(0, $usdRow['inbound'], 0.001);
        $this->assertEqualsWithDelta(20, $usdRow['outbound'], 0.001);
        $this->assertEqualsWithDelta(180, $usdRow['balance'], 0.001);
        $this->assertSame(['C1', 'C2'], $summary['movements']->pluck('serial')->all());

        Livewire::test(CashierDailyMovement::class)
            ->assertSuccessful()
            ->assertSee('العهدة')
            ->assertSee('الوارد')
            ->assertSee('الصادر')
            ->assertSee('الرصيد')
            ->assertSee('1,060.000')
            ->assertSee('180.000')
            ->assertSee('بيع USD 20.000');

        Livewire::test(CashierVaultBalanceWidget::class)
            ->assertSuccessful()
            ->assertSee('دينار ليبي')
            ->assertSee('دولار أمريكي')
            ->assertSee('1,060.000')
            ->assertSee('180.000');
    }

    private function balance(CashierVault $vault, Currency $currency, float $amount): void
    {
        $balance = new CashierVaultBalance;
        $balance->cashier_vault_id = $vault->id;
        $balance->currency_id = $currency->id;
        $balance->current_balance = $amount;
        $balance->save();
    }
}
