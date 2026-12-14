<?php

namespace Tests\Feature;

use App\Enums\BankOperationEffect;
use App\Enums\BankTransferMethod;
use App\Enums\UserRole;
use App\Filament\Pages\BankAccountStatement as BankAccountStatementPage;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankOperation;
use App\Models\BankOperationType;
use App\Models\BankTransfer;
use App\Models\Currency;
use App\Models\User;
use App\Services\BankAccountStatement;
use App\Services\BankAccountStatementPdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class BankAccountStatementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_statement_carries_the_opening_balance_and_lists_in_and_out(): void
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
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('local_bank_branch_id')->nullable();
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
        Schema::create('bank_operation_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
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
            $table->timestamps();
        });

        $lyd = Currency::withoutEvents(fn (): Currency => Currency::query()->create(['code' => 'LYD', 'name' => 'دينار ليبي', 'is_active' => true]));
        $usd = Currency::withoutEvents(fn (): Currency => Currency::query()->create(['code' => 'USD', 'name' => 'دولار أمريكي', 'is_active' => true]));
        $manager = User::factory()->create(['role' => UserRole::Admin, 'company' => 'sqlite', 'name' => 'المدير']);
        $cashier = User::factory()->create(['role' => UserRole::Cashier, 'company' => 'sqlite']);
        $this->actingAs($cashier);
        $this->assertFalse(BankAccountStatementPage::canAccess());

        $this->actingAs($manager);
        $account = BankAccount::withoutEvents(fn (): BankAccount => BankAccount::query()->create([
            'account_number' => '100',
            'type' => 'local',
            'is_active' => true,
        ]));
        $other = BankAccount::withoutEvents(fn (): BankAccount => BankAccount::query()->create([
            'account_number' => '200',
            'type' => 'local',
            'is_active' => true,
        ]));
        BankAccountBalance::withoutEvents(function () use ($account, $lyd): void {
            $balance = new BankAccountBalance;
            $balance->bank_account_id = $account->id;
            $balance->currency_id = $lyd->id;
            $balance->opening_balance = 1000;
            $balance->current_balance = 1150;
            $balance->save();
        });

        $deposit = BankOperationType::query()->create(['name' => 'إيداع', 'effect' => BankOperationEffect::In, 'is_active' => true]);
        BankOperation::query()->create([
            'bank_account_id' => $account->id,
            'currency_id' => $lyd->id,
            'bank_operation_type_id' => $deposit->id,
            'operation_date' => '2026-12-01',
            'amount' => 250,
        ]);
        BankOperation::query()->create([
            'bank_account_id' => $account->id,
            'currency_id' => $usd->id,
            'bank_operation_type_id' => $deposit->id,
            'operation_date' => '2026-12-01',
            'amount' => 40,
        ]);
        BankTransfer::query()->create([
            'from_bank_account_id' => $account->id,
            'to_bank_account_id' => $other->id,
            'currency_id' => $lyd->id,
            'transfer_date' => '2026-12-05',
            'amount' => 100,
            'method' => BankTransferMethod::Electronic,
        ]);

        $report = BankAccountStatement::make($account->id, $lyd->id);
        $this->assertEqualsWithDelta(1000, $report['opening'], 0.001);
        $this->assertEqualsWithDelta(250, $report['inbound_total'], 0.001);
        $this->assertEqualsWithDelta(100, $report['outbound_total'], 0.001);
        $this->assertEqualsWithDelta(1150, $report['closing'], 0.001);
        $this->assertSame('إيداع', $report['rows'][0]['title']);
        $this->assertEqualsWithDelta(1250, $report['rows'][0]['balance'], 0.001);
        $this->assertEqualsWithDelta(1150, $report['rows'][1]['balance'], 0.001);
        $this->assertSame('تحويل مصرفي', $report['rows'][1]['kind']);

        $filtered = BankAccountStatement::make($account->id, $lyd->id, '2026-12-05', '2026-12-05');
        $this->assertEqualsWithDelta(1250, $filtered['opening'], 0.001);
        $this->assertCount(1, $filtered['rows']);
        $this->assertEqualsWithDelta(1150, $filtered['closing'], 0.001);

        $this->assertTrue(BankAccountStatementPage::canAccess());
        Livewire::test(BankAccountStatementPage::class)
            ->fillForm([
                'bank_account_id' => $account->id,
                'currency_id' => $lyd->id,
            ])
            ->assertSee('كشف حساب مصرفي')
            ->assertSee('إيداع')
            ->assertSee('تحويل مصرفي')
            ->assertSee('1,150.000')
            ->assertSee('رصيد منقول')
            ->assertSee('تصدير PDF');

        $pdf = BankAccountStatementPdf::binary($account->id, $lyd->id);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(2000, strlen($pdf));

        $filteredPdf = BankAccountStatementPdf::binary($account->id, $lyd->id, '2026-12-05', '2026-12-05');
        $this->assertStringStartsWith('%PDF', $filteredPdf);
    }
}
