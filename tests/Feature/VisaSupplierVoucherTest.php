<?php

namespace Tests\Feature;

use App\Enums\BankAccountType;
use App\Enums\BranchMode;
use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Enums\VisaCardSettlement;
use App\Enums\VisaCardStage;
use App\Enums\VoucherType;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use App\Models\User;
use App\Models\VisaBank;
use App\Models\VisaBankBranch;
use App\Models\VisaSupplier;
use App\Models\VisaSupplierVoucher;
use App\Models\WorkDay;
use App\Services\VisaCardService;
use App\Services\VisaSupplierBalanceLedger;
use App\Services\VisaSupplierVoucherService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VisaSupplierVoucherTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashierVault $vault;

    private Currency $lyd;

    private VisaSupplier $known;

    private VisaSupplier $general;

    private VisaBank $bank;

    private VisaBankBranch $branch;

    private BankAccount $localBank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTables();

        $branch = Branch::query()->create([
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
        ]);

        CompanySetting::query()->create([
            'branch_mode' => BranchMode::Single,
        ]);

        $this->lyd = Currency::query()->create([
            'code' => 'LYD',
            'name' => 'دينار ليبي',
            'is_active' => true,
        ]);

        Currency::query()->create([
            'code' => 'USD',
            'name' => 'دولار أمريكي',
            'is_active' => true,
        ]);

        $this->cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
        ]);

        $this->vault = CashierVault::query()->create([
            'user_id' => $this->cashier->id,
            'branch_id' => $branch->id,
            'name' => 'عهدة الصراف',
            'is_active' => true,
        ]);

        $lydBalance = new CashierVaultBalance;
        $lydBalance->cashier_vault_id = $this->vault->id;
        $lydBalance->currency_id = $this->lyd->id;
        $lydBalance->current_balance = '10000.000';
        $lydBalance->save();

        WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);

        $this->bank = VisaBank::query()->create([
            'name' => 'مصرف الأمان',
            'is_active' => true,
        ]);

        $this->branch = VisaBankBranch::query()->create([
            'visa_bank_id' => $this->bank->id,
            'name' => 'طرابلس',
            'is_active' => true,
        ]);

        $this->general = new VisaSupplier;
        $this->general->name = 'بسام';
        $this->general->is_general = true;
        $this->general->save();

        $this->known = new VisaSupplier;
        $this->known->name = 'مورد معروف';
        $this->known->phone = '0911111111';
        $this->known->is_general = false;
        $this->known->save();

        $localBank = LocalBank::query()->create([
            'name' => 'مصرف محلي',
            'is_active' => true,
        ]);
        $localBranch = LocalBankBranch::query()->create([
            'local_bank_id' => $localBank->id,
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
        ]);
        $this->localBank = BankAccount::query()->create([
            'local_bank_branch_id' => $localBranch->id,
            'account_number' => 'LOC-9',
            'type' => BankAccountType::Local,
            'is_active' => true,
        ]);

        BankAccountBalance::query()->create([
            'bank_account_id' => $this->localBank->id,
            'currency_id' => $this->lyd->id,
            'opening_balance' => 500,
        ]);

        $this->actingAs($this->cashier);
    }

    public function test_purchase_creates_payment_voucher_and_partial_leaves_supplier_balance(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111001', 0, 100, [
            'visa_supplier_id' => $this->known->id,
            'paid_amount' => 30,
        ]), $this->cashier);

        $voucher = VisaSupplierVoucher::query()->where('visa_card_id', $card->id)->first();

        $this->assertInstanceOf(VisaSupplierVoucher::class, $voucher);
        $this->assertSame(VoucherType::Payment, $voucher->type);
        $this->assertEqualsWithDelta(30, (float) $voucher->amount, 0.001);
        $this->assertEqualsWithDelta(70, (float) VisaSupplierBalanceLedger::currentLyd((int) $this->known->id), 0.001);
        $this->assertEqualsWithDelta(9970, $this->vaultLyd(), 0.001);
    }

    public function test_manual_payment_and_receipt_update_balance_and_can_be_cancelled(): void
    {
        VisaCardService::purchase($this->payload('4111111111111002', 0, 100, [
            'visa_supplier_id' => $this->known->id,
            'paid_amount' => 20,
        ]), $this->cashier);

        $payment = VisaSupplierVoucherService::post([
            'type' => VoucherType::Payment->value,
            'visa_supplier_id' => $this->known->id,
            'amount' => 50,
            'settlement' => VisaCardSettlement::Cash->value,
            'voucher_date' => now()->toDateString(),
        ], $this->cashier);

        $this->assertEqualsWithDelta(30, (float) VisaSupplierBalanceLedger::currentLyd((int) $this->known->id), 0.001);
        $this->assertEqualsWithDelta(9930, $this->vaultLyd(), 0.001);
        $this->assertTrue($payment->dailyMovements()->where('kind', DailyMovementKind::VisaSupplierPayment->value)->exists());

        $receipt = VisaSupplierVoucherService::post([
            'type' => VoucherType::Receipt->value,
            'visa_supplier_id' => $this->known->id,
            'amount' => 10,
            'settlement' => VisaCardSettlement::Cash->value,
            'voucher_date' => now()->toDateString(),
        ], $this->cashier);

        $this->assertEqualsWithDelta(40, (float) VisaSupplierBalanceLedger::currentLyd((int) $this->known->id), 0.001);
        $this->assertEqualsWithDelta(9940, $this->vaultLyd(), 0.001);

        $receipt->cancel($this->cashier);

        $this->assertTrue($receipt->fresh()->isCancelled());
        $this->assertEqualsWithDelta(30, (float) VisaSupplierBalanceLedger::currentLyd((int) $this->known->id), 0.001);
        $this->assertEqualsWithDelta(9930, $this->vaultLyd(), 0.001);
        $this->assertTrue($receipt->dailyMovements()->where('kind', DailyMovementKind::VisaSupplierVoucherCancel->value)->exists());
    }

    public function test_general_supplier_manual_voucher_is_rejected_and_card_cancel_reverses_linked_voucher(): void
    {
        try {
            VisaSupplierVoucherService::post([
                'type' => VoucherType::Payment->value,
                'visa_supplier_id' => $this->general->id,
                'amount' => 10,
                'settlement' => VisaCardSettlement::Cash->value,
            ], $this->cashier);
            $this->fail('توقع رفض إيصال للزبون العام.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('visa_supplier_id', $exception->errors());
        }

        $card = VisaCardService::purchase($this->payload('4111111111111003', 0, 80, [
            'visa_supplier_id' => $this->known->id,
            'paid_amount' => 50,
        ]), $this->cashier);

        $this->assertEqualsWithDelta(30, (float) VisaSupplierBalanceLedger::currentLyd((int) $this->known->id), 0.001);
        $this->assertSame(1, VisaSupplierVoucher::query()->where('visa_card_id', $card->id)->count());

        $cancelled = VisaCardService::cancel($card, $this->cashier);

        $this->assertSame(VisaCardStage::Cancelled, $cancelled->stage);
        $this->assertSame(0, VisaSupplierVoucher::query()->where('visa_card_id', $card->id)->count());
        $this->assertEqualsWithDelta(0, (float) VisaSupplierBalanceLedger::currentLyd((int) $this->known->id), 0.001);
        $this->assertEqualsWithDelta(10000, $this->vaultLyd(), 0.001);
    }

    public function test_bank_settlement_payment_debits_local_account(): void
    {
        $voucher = VisaSupplierVoucherService::post([
            'type' => VoucherType::Payment->value,
            'visa_supplier_id' => $this->known->id,
            'amount' => 40,
            'settlement' => VisaCardSettlement::Bank->value,
            'bank_account_id' => $this->localBank->id,
            'voucher_date' => now()->toDateString(),
        ], $this->cashier);

        $this->assertSame(VisaCardSettlement::Bank, $voucher->settlement);
        $this->assertEqualsWithDelta(460, $this->bankLyd(), 0.001);
        $this->assertEqualsWithDelta(10000, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(-40, (float) VisaSupplierBalanceLedger::currentLyd((int) $this->known->id), 0.001);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(string $cardNumber, float $usd, float $price, array $overrides = []): array
    {
        return array_merge([
            'visa_bank_id' => $this->bank->id,
            'visa_bank_branch_id' => $this->branch->id,
            'account_number' => 'ACC-'.$cardNumber,
            'card_number' => $cardNumber,
            'holder_name' => 'محمد',
            'holder_identity' => 'جواز-1',
            'holder_phone' => '0910000000',
            'national_id' => '1200000000',
            'visa_supplier_id' => $this->general->id,
            'purchase_usd_balance' => $usd,
            'purchase_price' => $price,
            'paid_amount' => $price,
            'settlement' => VisaCardSettlement::Cash->value,
        ], $overrides);
    }

    private function vaultLyd(): float
    {
        return (float) CashierVaultBalance::query()
            ->where('cashier_vault_id', $this->vault->id)
            ->where('currency_id', $this->lyd->id)
            ->value('current_balance');
    }

    private function bankLyd(): float
    {
        return (float) BankAccountBalance::query()
            ->where('bank_account_id', $this->localBank->id)
            ->where('currency_id', $this->lyd->id)
            ->value('current_balance');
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
            $table->boolean('is_active')->default(true);
            $table->decimal('buy_cash_rate', 18, 6)->nullable();
            $table->decimal('buy_check_rate', 18, 6)->nullable();
            $table->decimal('sell_cash_rate', 18, 6)->nullable();
            $table->decimal('sell_check_rate', 18, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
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
            $table->timestamps();
        });

        Schema::create('local_banks', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('local_bank_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_bank_id')->constrained('local_banks')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_bank_branch_id')->constrained('local_bank_branches');
            $table->string('name')->nullable();
            $table->string('account_number')->unique();
            $table->string('type', 16);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_account_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
            $table->unique(['bank_account_id', 'currency_id']);
        });

        Schema::create('visa_banks', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('visa_bank_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visa_bank_id')->constrained('visa_banks')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['visa_bank_id', 'name']);
        });

        Schema::create('visa_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->boolean('is_general')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('visa_card_holders', function (Blueprint $table): void {
            $table->id();
            $table->string('national_id', 40)->unique();
            $table->string('phone', 30)->unique();
            $table->string('name');
            $table->string('identity', 255);
            $table->timestamps();
        });

        Schema::create('visa_cards', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 4)->unique();
            $table->foreignId('visa_bank_id')->constrained('visa_banks');
            $table->foreignId('visa_bank_branch_id')->constrained('visa_bank_branches');
            $table->string('account_number');
            $table->string('card_number', 16)->unique();
            $table->string('holder_name');
            $table->string('holder_identity', 255);
            $table->string('holder_phone', 30);
            $table->string('national_id', 40);
            $table->foreignId('visa_supplier_id')->constrained('visa_suppliers');
            $table->decimal('purchase_usd_balance', 18, 3)->default(0);
            $table->decimal('usd_balance', 18, 3)->default(0);
            $table->decimal('purchase_price', 18, 3);
            $table->decimal('paid_amount', 18, 3)->nullable();
            $table->string('purchase_settlement', 16)->nullable();
            $table->unsignedBigInteger('purchase_bank_account_id')->nullable();
            $table->decimal('total_cost', 18, 3);
            $table->string('stage', 16);
            $table->foreignId('work_day_id')->constrained('work_days');
            $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('sold_to')->nullable();
            $table->decimal('sale_price', 18, 3)->nullable();
            $table->decimal('profit', 18, 3)->nullable();
            $table->dateTime('sold_at')->nullable();
            $table->decimal('withdraw_amount', 18, 3)->nullable();
            $table->decimal('withdraw_commission', 18, 3)->nullable();
            $table->decimal('withdraw_net', 18, 3)->nullable();
            $table->decimal('usd_unit_cost', 18, 6)->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->text('notes')->nullable();
            $table->date('delivered_at')->nullable();
            $table->date('returned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('visa_card_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visa_card_id')->constrained('visa_cards')->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('stage', 16);
            $table->date('event_date');
            $table->decimal('lyd_amount', 18, 3)->default(0);
            $table->decimal('usd_amount', 18, 3)->nullable();
            $table->decimal('commission', 18, 3)->nullable();
            $table->decimal('net_usd', 18, 3)->nullable();
            $table->string('settlement', 16)->nullable();
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->string('sold_to')->nullable();
            $table->decimal('profit', 18, 3)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('work_day_id')->constrained('work_days');
            $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });

        Schema::create('visa_supplier_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('visa_supplier_id')->constrained('visa_suppliers')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
            $table->unique(['visa_supplier_id', 'currency_id']);
        });

        Schema::create('visa_supplier_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 16);
            $table->foreignId('visa_supplier_id')->constrained('visa_suppliers');
            $table->decimal('amount', 18, 3);
            $table->date('voucher_date');
            $table->string('settlement', 16)->default('cash');
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->foreignId('visa_card_id')->nullable()->constrained('visa_cards')->nullOnDelete();
            $table->foreignId('work_day_id')->constrained('work_days');
            $table->foreignId('cashier_vault_id')->nullable()->constrained('cashier_vaults');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $this->createDailyMovementTables();
    }
}
