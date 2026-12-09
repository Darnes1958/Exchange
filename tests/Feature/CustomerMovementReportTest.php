<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Filament\Pages\CustomerMovementReport as CustomerMovementReportPage;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerMovementReport;
use App\Services\CustomerMovementReportPdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerMovementReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('branch_mode', 16)->default('single');
            $table->boolean('opening_phase')->default(false);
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

        Schema::create('customer_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->timestamps();
        });

        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('exchange_deals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id')->nullable();
            $table->string('type', 16);
            $table->string('payment', 16)->default('cash');
            $table->unsignedBigInteger('cashier_vault_id')->nullable();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('quantity', 18, 3);
            $table->decimal('rate', 18, 6);
            $table->decimal('lyd_amount', 18, 3);
            $table->decimal('paid_amount', 18, 3)->default(0);
            $table->string('status', 16)->default('posted');
            $table->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 16);
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('amount', 18, 3);
            $table->decimal('rate', 18, 6)->default(1);
            $table->decimal('lyd_amount', 18, 3)->default(0);
            $table->date('voucher_date');
            $table->unsignedBigInteger('exchange_deal_id')->nullable();
            $table->timestamps();
        });
    }

    public function test_the_statement_opens_with_carried_balance_and_runs_deals_then_vouchers(): void
    {
        Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => false,
        ]);

        $lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $usd = Currency::query()->create(['code' => 'USD', 'name' => 'دولار', 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'سالم', 'phone' => '0910000000', 'is_general' => false]);
        DB::table('customer_balances')->insert([
            'customer_id' => $customer->id,
            'currency_id' => $lyd->id,
            'opening_balance' => -20,
            'current_balance' => 50,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $dealId = DB::table('exchange_deals')->insertGetId([
            'type' => TradeSide::Sell->value,
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'quantity' => 10,
            'rate' => 5,
            'lyd_amount' => 50,
            'paid_amount' => 20,
            'status' => DealStatus::Posted->value,
            'created_at' => '2026-12-02 10:00:00',
            'updated_at' => '2026-12-02 10:00:00',
        ]);
        DB::table('exchange_deals')->insert([
            'type' => TradeSide::Sell->value,
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'quantity' => 4,
            'rate' => 5,
            'lyd_amount' => 20,
            'status' => DealStatus::Cancelled->value,
            'created_at' => '2026-12-02 11:00:00',
            'updated_at' => '2026-12-02 11:00:00',
        ]);

        DB::table('vouchers')->insert([
            [
                'type' => VoucherType::Receipt->value,
                'customer_id' => $customer->id,
                'currency_id' => $lyd->id,
                'amount' => 20,
                'rate' => 1,
                'lyd_amount' => 20,
                'voucher_date' => '2026-12-02',
                'exchange_deal_id' => $dealId,
                'created_at' => '2026-12-02 10:05:00',
                'updated_at' => '2026-12-02 10:05:00',
            ],
            [
                'type' => VoucherType::Payment->value,
                'customer_id' => $customer->id,
                'currency_id' => $lyd->id,
                'amount' => 10,
                'rate' => 1,
                'lyd_amount' => 10,
                'voucher_date' => '2026-12-03',
                'exchange_deal_id' => null,
                'created_at' => '2026-12-03 09:00:00',
                'updated_at' => '2026-12-03 09:00:00',
            ],
        ]);

        $report = CustomerMovementReport::make($customer->id);

        $this->assertSame('سالم', $report['customer']['name']);
        $this->assertEquals(-20.0, $report['opening']);
        $this->assertSame(['بيع', 'قبض', 'دفع'], array_column($report['rows'], 'kind'));
        $this->assertEquals(50.0, $report['rows'][0]['debit']);
        $this->assertEquals(30.0, $report['rows'][0]['balance']);
        $this->assertEquals(20.0, $report['rows'][1]['credit']);
        $this->assertEquals(10.0, $report['rows'][1]['balance']);
        $this->assertEquals(10.0, $report['rows'][2]['debit']);
        $this->assertEquals(20.0, $report['rows'][2]['balance']);
        $this->assertEquals(20.0, $report['closing']);
        $this->assertEquals(50.0, $report['stored']);
        $this->assertEquals(60.0, $report['debit_total']);
        $this->assertEquals(20.0, $report['credit_total']);
        $this->assertCount(3, $report['rows']);

        $filtered = CustomerMovementReport::make($customer->id, '2026-12-03', '2026-12-03');
        $this->assertEquals(10.0, $filtered['opening']);
        $this->assertSame(['دفع'], array_column($filtered['rows'], 'kind'));
        $this->assertEquals(20.0, $filtered['closing']);

        $this->assertNull(CustomerMovementReport::make(null));

        $general = new Customer;
        $general->forceFill(['name' => 'عام', 'is_general' => true])->save();
        $this->assertNull(CustomerMovementReport::make($general->id));

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
        ]);

        $this->actingAs($admin)
            ->get('/admin/customer-movement-report?customer_id='.$customer->id)
            ->assertOk()
            ->assertSee('تقرير حركة زبون')
            ->assertSee('سالم')
            ->assertSee('رصيد منقول')
            ->assertSee('رصيد نهائي')
            ->assertSee('بيع')
            ->assertSee('قبض')
            ->assertSee('-20.000')
            ->assertSee('20.000')
            ->assertSee('تصدير PDF');

        $pdf = CustomerMovementReportPdf::binary($customer->id);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(2000, strlen($pdf));

        $filteredPdf = CustomerMovementReportPdf::binary($customer->id, '2026-12-03', '2026-12-03');
        $this->assertStringStartsWith('%PDF', $filteredPdf);

        $this->actingAs($cashier);
        $this->assertTrue(CustomerMovementReportPage::canAccess());
        $this->actingAs($cashier)
            ->get('/admin/customer-movement-report')
            ->assertOk();
    }
}
