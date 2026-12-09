<?php

namespace Tests\Feature;

use App\Enums\BranchMode;
use App\Enums\UserRole;
use App\Enums\VoucherType;
use App\Filament\Resources\CustodyHandovers\CustodyHandoverResource;
use App\Filament\Resources\CustodyHandovers\Pages\CreateCustodyHandover;
use App\Filament\Resources\CustodyHandovers\Pages\ListCustodyHandovers;
use App\Filament\Resources\ExchangeDeals\ExchangeDealResource;
use App\Filament\Resources\ExternalDeposits\ExternalDepositResource;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\CustodyHandover;
use App\Models\Customer;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\Voucher;
use App\Models\WorkDay;
use App\Services\DailyCustodyService;
use App\Services\ExchangeTradeService;
use App\Services\ExternalBankMovementService;
use App\Support\WorkDayGate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class WorkDayGateTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $cashier;

    private Currency $lyd;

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
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_general')->default(false);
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
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('opened_by_user_id')->nullable();
            $table->string('opened_by_name')->nullable();
            $table->unsignedBigInteger('closed_by_user_id')->nullable();
            $table->string('closed_by_name')->nullable();
            $table->timestamps();
        });
        Schema::create('custody_handovers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('work_day_id');
            $table->string('type', 16);
            $table->unsignedBigInteger('cashier_vault_id');
            $table->unsignedBigInteger('main_vault_id');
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
        $this->createDailyMovementTables();

        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
            'opening_phase' => false,
        ]);
        $branch = Branch::query()->create(['name' => 'الفرع', 'is_active' => true]);
        $this->lyd = Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]);
        $this->manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'name' => 'المدير',
        ]);
        $this->cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'name' => 'الصراف',
        ]);
        $this->actingAs($this->manager);
        $main = MainVault::query()->create([
            'branch_id' => $branch->id,
            'name' => 'الخزينة',
            'is_active' => true,
        ]);
        $balance = MainVaultBalance::query()->create([
            'main_vault_id' => $main->id,
            'currency_id' => $this->lyd->id,
            'opening_balance' => 100,
        ]);
        $balance->setCurrentBalance(100);
        $balance->save();
        $this->cashierVault = CashierVault::query()->create([
            'branch_id' => $branch->id,
            'user_id' => $this->cashier->id,
            'name' => 'عهدة الصراف',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_date_conflict_stops_financial_operations_until_custody_is_returned_and_a_new_day_opens(): void
    {
        $opened = DailyCustodyService::open($this->manager);
        $this->handOver('issue', 40);
        $this->assertFalse(WorkDayGate::blocksOperations());
        $this->assertSame(now()->toDateString(), $opened->work_date?->toDateString());

        Livewire::test(ListCustodyHandovers::class)
            ->assertActionVisible('issue')
            ->assertActionVisible('receive');

        Livewire::withQueryParams(['type' => 'issue'])
            ->test(CreateCustodyHandover::class)
            ->assertSee('تسليم عهدة')
            ->assertDontSee('استلام عهدة')
            ->assertDontSee('الحركة');

        Livewire::withQueryParams(['type' => 'return'])
            ->test(CreateCustodyHandover::class)
            ->assertSee('استلام عهدة')
            ->assertDontSee('تسليم عهدة')
            ->assertDontSee('الحركة');

        Carbon::setTestNow(now()->addDay()->startOfDay());

        Livewire::test(ListCustodyHandovers::class)
            ->assertActionHidden('issue')
            ->assertActionVisible('receive');

        $this->assertTrue(WorkDayGate::blocksOperations());
        $this->assertStringContainsString('تُسلَّم العهد', WorkDayGate::message());
        $this->actingAs($this->cashier);
        $this->assertFalse(ExchangeDealResource::canCreate());
        $this->actingAs($this->manager);
        $this->assertFalse(VoucherResource::canCreate());
        $this->assertFalse(ExternalDepositResource::canCreate());

        try {
            ExchangeTradeService::trade([], $this->cashier);
            $this->fail('البيع يجب أن يتوقف عند تعارض التاريخ.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('work_date', $exception->errors());
        }

        $customer = new Customer;
        $customer->forceFill(['name' => 'سالم', 'is_general' => false])->save();

        try {
            Voucher::query()->create([
                'type' => VoucherType::Receipt,
                'customer_id' => $customer->id,
                'amount' => 5,
                'voucher_date' => now()->toDateString(),
            ]);
            $this->fail('الإيصال يجب أن يتوقف عند تعارض التاريخ.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('work_date', $exception->errors());
        }

        try {
            ExternalBankMovementService::post([], $this->manager);
            $this->fail('حركة الحساب الخارجي يجب أن تتوقف عند تعارض التاريخ.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('work_date', $exception->errors());
        }

        try {
            $this->handOver('issue', 10);
            $this->fail('تسليم عهدة جديدة يجب أن يتوقف عند تعارض التاريخ.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('work_date', $exception->errors());
        }

        $this->assertSame(0, Voucher::query()->count());
        $this->handOver('return', 40);
        $closed = DailyCustodyService::close($this->manager);
        $reopened = DailyCustodyService::open($this->manager);

        $this->assertSame($opened->id, $closed->id);
        $this->assertNotSame($opened->id, $reopened->id);
        $this->assertSame(now()->toDateString(), $reopened->work_date?->toDateString());
        $this->assertFalse(WorkDayGate::blocksOperations());
        $this->assertNull(WorkDay::query()->whereKey($opened->id)->where('status', 'open')->first());
    }

    public function test_receiving_custody_fills_the_cashier_vault_and_keeps_amounts_editable(): void
    {
        DailyCustodyService::open($this->manager);
        $this->handOver('issue', 40);

        $receive = Livewire::withQueryParams(['type' => 'return'])
            ->test(CreateCustodyHandover::class)
            ->set('data.cashier_vault_id', $this->cashierVault->id);

        $lines = collect($receive->get('data.lines'))
            ->filter(fn (mixed $line): bool => is_array($line) && filled($line['currency_id'] ?? null));

        $this->assertCount(1, $lines);
        $line = $lines->first();
        $this->assertSame($this->lyd->id, (int) $line['currency_id']);
        $this->assertEqualsWithDelta(40, (float) str_replace(',', '', (string) $line['amount']), 0.001);

        $key = $lines->keys()->first();
        $receive->set('data.lines.'.$key.'.amount', '15');
        $updated = (float) str_replace(',', '', (string) $receive->get('data.lines.'.$key.'.amount'));
        $this->assertEqualsWithDelta(15, $updated, 0.001);
        $receive->assertSee('عجز')
            ->assertSee('images/currencies/lyd.svg');

        $issue = Livewire::withQueryParams(['type' => 'issue'])
            ->test(CreateCustodyHandover::class)
            ->set('data.cashier_vault_id', $this->cashierVault->id);

        $filled = collect($issue->get('data.lines'))
            ->filter(fn (mixed $line): bool => is_array($line) && filled($line['currency_id'] ?? null));

        $this->assertCount(0, $filled);
    }

    public function test_a_return_stores_the_deficit_or_surplus_against_the_cashier_balance(): void
    {
        DailyCustodyService::open($this->manager);
        $this->handOver('issue', 40);

        $short = $this->handOver('return', 30);
        $shortLine = $short->lines()->first();
        $this->assertEqualsWithDelta(40, (float) $shortLine?->expected_amount, 0.001);
        $this->assertEqualsWithDelta(-10, (float) $shortLine?->variance_amount, 0.001);
        $this->assertEqualsWithDelta(10, (float) CashierVaultBalance::query()->where('cashier_vault_id', $this->cashierVault->id)->value('current_balance'), 0.001);
        $this->assertEqualsWithDelta(90, (float) MainVaultBalance::query()->value('current_balance'), 0.001);

        $extra = $this->handOver('return', 15);
        $extraLine = $extra->lines()->first();
        $this->assertEqualsWithDelta(10, (float) $extraLine?->expected_amount, 0.001);
        $this->assertEqualsWithDelta(5, (float) $extraLine?->variance_amount, 0.001);
        $this->assertEqualsWithDelta(0, (float) CashierVaultBalance::query()->where('cashier_vault_id', $this->cashierVault->id)->value('current_balance'), 0.001);
        $this->assertEqualsWithDelta(105, (float) MainVaultBalance::query()->value('current_balance'), 0.001);
        $this->assertStringContainsString('فائض', (string) $extra->dailyMovement?->title);
    }

    public function test_a_zero_custody_amount_is_stored_and_a_negative_one_is_rejected(): void
    {
        DailyCustodyService::open($this->manager);
        $this->handOver('issue', 40);

        $zero = $this->handOver('return', 0);
        $line = $zero->lines()->first();
        $this->assertEqualsWithDelta(0, (float) $line?->amount, 0.001);
        $this->assertEqualsWithDelta(40, (float) $line?->expected_amount, 0.001);
        $this->assertEqualsWithDelta(-40, (float) $line?->variance_amount, 0.001);
        $this->assertEqualsWithDelta(40, (float) CashierVaultBalance::query()->where('cashier_vault_id', $this->cashierVault->id)->value('current_balance'), 0.001);
        $this->assertEqualsWithDelta(60, (float) MainVaultBalance::query()->value('current_balance'), 0.001);

        Livewire::withQueryParams(['type' => 'return'])
            ->test(CreateCustodyHandover::class)
            ->fillForm([
                'cashier_vault_id' => $this->cashierVault->id,
                'lines' => [
                    ['currency_id' => $this->lyd->id, 'amount' => 0],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        try {
            $this->handOver('issue', -1);
            $this->fail('المبلغ السالب يجب أن يُرفض.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('سالباً', (string) collect($exception->errors())->flatten()->first());
        }
    }

    public function test_the_amount_column_is_the_field_that_accepts_the_handover_amount(): void
    {
        DailyCustodyService::open($this->manager);

        $issue = Livewire::withQueryParams(['type' => 'issue'])
            ->test(CreateCustodyHandover::class)
            ->fillForm([
                'cashier_vault_id' => $this->cashierVault->id,
                'lines' => [
                    ['currency_id' => $this->lyd->id, 'amount' => '5'],
                ],
            ]);

        $issueHtml = $issue->html();
        $this->assertStringNotContainsString('<td class="fi-hidden">', $issueHtml);
        $this->assertStringContainsString('id="form.lines.0.amount"', $issueHtml);
        $this->assertStringNotContainsString('id="form.lines.0.expected_amount"', $issueHtml);

        $return = Livewire::withQueryParams(['type' => 'return'])
            ->test(CreateCustodyHandover::class)
            ->fillForm([
                'cashier_vault_id' => $this->cashierVault->id,
                'lines' => [
                    ['currency_id' => $this->lyd->id, 'amount' => '5'],
                ],
            ]);

        $returnHtml = $return->html();
        $this->assertStringNotContainsString('<td class="fi-hidden">', $returnHtml);
        $this->assertStringContainsString('id="form.lines.0.amount"', $returnHtml);
        $this->assertStringContainsString('id="form.lines.0.expected_amount"', $returnHtml);
        $this->assertStringContainsString('id="form.lines.0.variance_display"', $returnHtml);
        $this->assertStringContainsString('رصيد الخزينة', $returnHtml);
        $this->assertStringContainsString('الفرق', $returnHtml);
        $this->assertStringContainsString('قائمة', $returnHtml);
    }

    public function test_the_custody_list_marks_returned_handovers_and_leaves_open_issues(): void
    {
        DailyCustodyService::open($this->manager);
        $issue = $this->handOver('issue', 40);

        Livewire::test(ListCustodyHandovers::class)
            ->assertSee('قائمة')
            ->assertDontSee('مستلمة')
            ->assertTableActionVisible('receiveCustody', $issue)
            ->assertSee('cashier='.$this->cashierVault->id)
            ->assertSee('handover='.$issue->id);

        $page = Livewire::withQueryParams([
            'type' => 'return',
            'cashier' => $this->cashierVault->id,
            'handover' => $issue->id,
        ])->test(CreateCustodyHandover::class);

        $page->assertSee('عهدة الصراف — الصراف')->assertSee('قائمة');
        $line = array_values($page->get('data')['lines'])[0];
        $this->assertSame((string) $this->lyd->id, (string) $line['currency_id']);
        $this->assertSame('40.000', $line['amount']);
        $this->assertFalse($line['received']);

        $return = $this->handOver('return', 40);

        Livewire::test(ListCustodyHandovers::class)
            ->assertSee('مستلمة')
            ->assertSee('قائمة')
            ->assertTableActionVisible('receiveCustody', $issue)
            ->assertTableActionHidden('receiveCustody', $return);

        DailyCustodyService::handOver(
            [
                'type' => 'return',
                'cashier_vault_id' => $this->cashierVault->id,
                'source_handover_id' => $issue->id,
            ],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 0],
            ],
            $this->manager,
        );

        $issue->refresh();
        $this->assertTrue($issue->wasReceived());

        Livewire::test(ListCustodyHandovers::class)
            ->assertSee('مستلمة')
            ->assertDontSee('قائمة')
            ->assertTableActionHidden('receiveCustody', $issue);

        Livewire::withQueryParams([
            'type' => 'return',
            'cashier' => $this->cashierVault->id,
        ])
            ->test(CreateCustodyHandover::class)
            ->assertSchemaStateSet([
                'cashier_vault_id' => $this->cashierVault->id,
            ])
            ->assertSee('عهدة الصراف')
            ->assertSee('مستلمة');
    }

    public function test_the_return_screen_marks_received_currencies_and_keeps_open_ones_editable(): void
    {
        DailyCustodyService::open($this->manager);
        $usd = Currency::withoutEvents(fn (): Currency => Currency::query()->create([
            'code' => 'USD',
            'name' => 'دولار',
            'is_active' => true,
        ]));
        $main = MainVault::query()->first();
        $usdBalance = MainVaultBalance::query()->create([
            'main_vault_id' => $main->id,
            'currency_id' => $usd->id,
            'opening_balance' => 20,
        ]);
        $usdBalance->setCurrentBalance(20);
        $usdBalance->save();

        DailyCustodyService::handOver(
            ['type' => 'issue', 'cashier_vault_id' => $this->cashierVault->id],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 40],
                ['currency_id' => $usd->id, 'amount' => 10],
            ],
            $this->manager,
        );
        DailyCustodyService::handOver(
            ['type' => 'return', 'cashier_vault_id' => $this->cashierVault->id],
            [
                ['currency_id' => $this->lyd->id, 'amount' => 40],
            ],
            $this->manager,
        );

        $lines = array_values(CustodyHandoverResource::cashierVaultLines($this->cashierVault->id));
        $open = collect($lines)->first(fn (array $line): bool => (int) $line['currency_id'] === $usd->id);
        $received = collect($lines)->first(fn (array $line): bool => (int) $line['currency_id'] === $this->lyd->id);

        $this->assertFalse($open['received']);
        $this->assertSame('10.000', $open['amount']);
        $this->assertTrue($received['received']);
        $this->assertSame('40.000', $received['amount']);

        $notice = CustodyHandoverResource::varianceNoticeHtml([
            $received,
            $open,
        ]);
        $this->assertStringContainsString('background:#fef2f2', $notice->toHtml());
        $this->assertStringContainsString('فائض', $notice->toHtml());

        $html = Livewire::withQueryParams(['type' => 'return'])
            ->test(CreateCustodyHandover::class)
            ->fillForm([
                'cashier_vault_id' => $this->cashierVault->id,
                'lines' => $lines,
            ])
            ->html();

        $this->assertStringContainsString('✓ مستلمة', $html);
        $this->assertStringContainsString('قائمة', $html);
        $this->assertDoesNotMatchRegularExpression('/<input(?=[^>]*id="form\.lines\.1\.amount")(?=[^>]*disabled)[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input(?=[^>]*id="form\.lines\.0\.amount")(?=[^>]*disabled)[^>]*>/', $html);
    }

    private function handOver(string $type, float $amount): CustodyHandover
    {
        return DailyCustodyService::handOver(
            [
                'type' => $type,
                'cashier_vault_id' => $this->cashierVault->id,
            ],
            [
                ['currency_id' => $this->lyd->id, 'amount' => $amount],
            ],
            $this->manager,
        );
    }
}
