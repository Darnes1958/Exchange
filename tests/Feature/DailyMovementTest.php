<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\CustodyMovement;
use App\Enums\DailyMovementPrefix;
use App\Enums\DealStatus;
use App\Enums\ExternalBankDirection;
use App\Enums\ExternalBankPurpose;
use App\Enums\TradeSide;
use App\Enums\UserRole;
use App\Filament\Resources\DailyMovements\DailyMovementResource;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\DailyMovement;
use App\Models\ExternalAccount;
use App\Models\ExternalSource;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\DailyCustodyService;
use App\Services\ExchangeTradeService;
use App\Services\ExternalBankMovementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DailyMovementTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Branch $otherBranch;

    private MainVault $vault;

    private MainVault $otherVault;

    private Currency $lyd;

    private Currency $usd;

    private Customer $customer;

    private User $cashier;

    private User $otherCashier;

    private User $manager;

    private User $general;

    private CashierVault $cashierVault;

    private CashierVault $otherCashierVault;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTables();

        $this->branch = Branch::query()->create([
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
        ]);

        $this->otherBranch = Branch::query()->create([
            'name' => 'فرع آخر',
            'is_active' => true,
        ]);

        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Multiple,
        ]);

        $this->lyd = Currency::query()->create([
            'code' => 'LYD',
            'name' => 'دينار ليبي',
            'symbol' => 'د.ل',
            'decimal_places' => 3,
            'is_active' => true,
        ]);

        $this->usd = Currency::query()->create([
            'code' => 'USD',
            'name' => 'دولار أمريكي',
            'symbol' => '$',
            'decimal_places' => 2,
            'is_active' => true,
        ]);

        $this->vault = MainVault::query()->create([
            'branch_id' => $this->branch->id,
            'name' => 'الخزينة الرئيسية',
            'is_active' => true,
        ]);

        $this->otherVault = MainVault::query()->create([
            'branch_id' => $this->otherBranch->id,
            'name' => 'خزينة الفرع الآخر',
            'is_active' => true,
        ]);

        $this->customer = new Customer;
        $this->customer->forceFill([
            'name' => 'عام',
            'is_general' => true,
        ])->save();

        $this->manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'branch_id' => $this->branch->id,
        ]);

        $this->general = User::factory()->create([
            'role' => UserRole::SupperAdmin,
            'company' => 'sqlite',
        ]);

        $this->cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'branch_id' => $this->branch->id,
        ]);

        $this->otherCashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'branch_id' => $this->otherBranch->id,
        ]);

        $this->cashierVault = CashierVault::query()->create([
            'user_id' => $this->cashier->id,
            'name' => 'عهدة الصراف',
            'is_active' => true,
        ]);

        $this->otherCashierVault = CashierVault::query()->create([
            'user_id' => $this->otherCashier->id,
            'name' => 'عهدة صراف آخر',
            'is_active' => true,
        ]);
    }

    public function test_cashier_issue_is_c1_and_sequences_are_per_user_and_reset_on_new_day(): void
    {
        $this->putMainBalance($this->vault, $this->lyd, 1000);
        $this->putMainBalance($this->vault, $this->usd, 100);
        $this->putMainBalance($this->otherVault, $this->lyd, 500);
        $this->putMainBalance($this->otherVault, $this->usd, 50);

        $this->actingAs($this->manager);
        DailyCustodyService::open($this->manager);

        $handover = DailyCustodyService::handOver(
            [
                'type' => CustodyMovement::Issue->value,
                'cashier_vault_id' => $this->cashierVault->id,
            ],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 200],
                ['currency_id' => $this->usd->id, 'amount' => 40],
            ],
            $this->manager,
        );

        $first = $handover->dailyMovement;
        $this->assertSame('C1', $first?->serial);
        $this->assertSame(DailyMovementPrefix::Cashier, $first?->prefix);
        $this->assertSame(['LYD', 'USD'], $first?->currencyCodes());
        $this->assertStringContainsString('images/currencies/usd.svg', (string) $first?->currencyFlagHtml());
        $this->assertSame($this->cashier->id, $first?->user_id);
        $this->assertSame($this->branch->id, $first?->branch_id);

        $this->actingAs($this->cashier);
        $deal = ExchangeTradeService::trade([
            'type' => TradeSide::Sell->value,
            'customer_id' => $this->customer->id,
            'currency_id' => $this->usd->id,
            'quantity' => 10,
            'rate' => 5,
        ], $this->cashier);

        $this->assertSame('C2', $deal->dailyMovement?->serial);
        $this->assertSame(['USD'], $deal->dailyMovement?->currencyCodes());

        $cancelled = ExchangeTradeService::cancelSale($deal, $this->cashier);
        $this->assertSame(DealStatus::Cancelled, $cancelled->status);
        $this->assertSame('C2', $cancelled->dailyMovement?->serial);
        $this->assertSame(['C2', 'C3'], $cancelled->dailyMovements()->orderBy('id')->pluck('serial')->all());

        $this->actingAs($this->manager);
        $otherIssue = DailyCustodyService::handOver(
            [
                'type' => CustodyMovement::Issue->value,
                'cashier_vault_id' => $this->otherCashierVault->id,
            ],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 50],
            ],
            $this->manager,
        );

        $this->assertSame('C1', $otherIssue->dailyMovement?->serial);
        $this->assertSame($this->otherCashier->id, $otherIssue->dailyMovement?->user_id);

        $account = ExternalAccount::query()->create([
            'name' => 'تركيا',
            'is_active' => true,
        ]);
        $source = ExternalSource::query()->create(['name' => 'حوالة']);

        $deposit = ExternalBankMovementService::post([
            'direction' => ExternalBankDirection::Deposit->value,
            'purpose' => ExternalBankPurpose::Funds->value,
            'reference' => 'ايداع1',
            'external_account_id' => $account->id,
            'currency_id' => $this->usd->id,
            'amount' => 25,
            'rate' => 6,
            'external_source_id' => $source->id,
        ], $this->manager);

        $this->assertSame('M1', $deposit->dailyMovement?->serial);
        $this->assertSame(['USD'], $deposit->dailyMovement?->currencyCodes());
        $this->assertSame(DailyMovementPrefix::Manager, $deposit->dailyMovement?->prefix);
        $this->assertSame($this->manager->id, $deposit->dailyMovement?->user_id);

        $this->actingAs($this->manager);
        $this->assertTrue(DailyMovementResource::canAccess());
        $this->assertSame(
            [$this->branch->id],
            DailyMovementResource::getEloquentQuery()->pluck('branch_id')->unique()->values()->all(),
        );

        $this->actingAs($this->general);
        $this->assertGreaterThan(1, DailyMovementResource::getEloquentQuery()->pluck('branch_id')->unique()->count());

        $this->actingAs($this->cashier);
        $this->assertFalse(DailyMovementResource::canAccess());

        DailyCustodyService::handOver(
            [
                'type' => CustodyMovement::Return->value,
                'cashier_vault_id' => $this->cashierVault->id,
            ],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 200],
                ['currency_id' => $this->usd->id, 'amount' => 40],
            ],
            $this->manager,
        );
        DailyCustodyService::handOver(
            [
                'type' => CustodyMovement::Return->value,
                'cashier_vault_id' => $this->otherCashierVault->id,
            ],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 50],
            ],
            $this->manager,
        );

        DailyCustodyService::close($this->manager);

        try {
            ExternalBankMovementService::post([
                'direction' => ExternalBankDirection::Deposit->value,
                'purpose' => ExternalBankPurpose::Funds->value,
                'reference' => 'بعد الاقفال',
                'external_account_id' => $account->id,
                'currency_id' => $this->usd->id,
                'amount' => 1,
                'rate' => 6,
                'external_source_id' => $source->id,
            ], $this->manager);
            $this->fail('توقع رفض الحركة بعد إقفال اليوم.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('purpose', $exception->errors());
        }

        DailyCustodyService::open($this->manager);

        $newIssue = DailyCustodyService::handOver(
            [
                'type' => CustodyMovement::Issue->value,
                'cashier_vault_id' => $this->cashierVault->id,
            ],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 10],
            ],
            $this->manager,
        );

        $this->assertSame('C1', $newIssue->dailyMovement?->serial);
        $this->assertSame(1, DailyMovement::query()->where('work_day_id', WorkDay::current()?->id)->where('user_id', $this->cashier->id)->count());
    }

    private function putMainBalance(MainVault $vault, Currency $currency, float $amount): void
    {
        $balance = MainVaultBalance::query()->create([
            'main_vault_id' => $vault->id,
            'currency_id' => $currency->id,
            'opening_balance' => $amount,
        ]);

        $this->assertEqualsWithDelta($amount, (float) $balance->current_balance, 0.001);
    }

    private function createTables(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('branch_mode', 16)->default('single');
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->string('symbol', 10)->nullable();
            $table->unsignedTinyInteger('decimal_places')->default(3);
            $table->boolean('is_active')->default(true);
            $table->decimal('buy_cash_rate', 18, 6)->nullable();
            $table->decimal('buy_check_rate', 18, 6)->nullable();
            $table->decimal('sell_cash_rate', 18, 6)->nullable();
            $table->decimal('sell_check_rate', 18, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('main_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained('branches');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('main_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('main_vault_id')->constrained('main_vaults')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
            $table->unique(['main_vault_id', 'currency_id']);
        });

        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('cashier_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cashier_vault_id')->constrained('cashier_vaults')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
            $table->unique(['cashier_vault_id', 'currency_id']);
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

        Schema::create('custody_handovers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_day_id')->constrained('work_days');
            $table->string('type', 16);
            $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
            $table->foreignId('main_vault_id')->constrained('main_vaults');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('source_handover_id')->nullable();
            $table->timestamps();
        });

        Schema::create('custody_handover_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('custody_handover_id')->constrained('custody_handovers')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('amount', 18, 3);
            $table->decimal('expected_amount', 18, 3)->nullable();
            $table->decimal('variance_amount', 18, 3)->nullable();
            $table->timestamps();
            $table->unique(['custody_handover_id', 'currency_id']);
        });

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_general')->default(false);
            $table->timestamps();
        });

        Schema::create('exchange_deals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_day_id')->constrained('work_days');
            $table->string('type', 16);
            $table->string('payment', 16)->default('cash');
            $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
            $table->foreignId('customer_id')->constrained('customers');
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->foreignId('currency_id')->constrained('currencies');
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
            $table->timestamps();
        });

        Schema::create('exchange_deal_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exchange_deal_id')->constrained('exchange_deals');
            $table->string('action', 16);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('details');
            $table->json('before');
            $table->json('after')->nullable();
            $table->timestamps();
        });

        Schema::create('external_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('external_account_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('external_account_id')->constrained('external_accounts')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
            $table->unique(['external_account_id', 'currency_id']);
        });

        Schema::create('external_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('external_bank_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('external_account_id')->constrained('external_accounts');
            $table->string('direction', 16);
            $table->string('purpose', 16);
            $table->string('reference', 64);
            $table->date('movement_date');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('amount', 18, 3);
            $table->decimal('rate', 18, 6);
            $table->decimal('counter_amount', 18, 3);
            $table->string('settlement', 16)->nullable();
            $table->unsignedBigInteger('local_bank_account_id')->nullable();
            $table->unsignedBigInteger('main_vault_id')->nullable();
            $table->unsignedBigInteger('external_source_id')->nullable();
            $table->unsignedBigInteger('external_beneficiary_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });

        $this->createDailyMovementTables();
    }
}
