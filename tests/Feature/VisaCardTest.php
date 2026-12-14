<?php

namespace Tests\Feature;

use App\Enums\BankAccountType;
use App\Enums\BranchMode;
use App\Enums\UserRole;
use App\Enums\VisaCardEventType;
use App\Enums\VisaCardSettlement;
use App\Enums\VisaCardStage;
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
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Models\VisaBank;
use App\Models\VisaBankBranch;
use App\Models\VisaCard;
use App\Models\VisaCardHolder;
use App\Models\VisaSupplier;
use App\Models\VisaSupplierBalance;
use App\Models\VisaSupplierVoucher;
use App\Models\WorkDay;
use App\Services\VisaCardService;
use App\Services\VisaSupplierBalanceLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VisaCardTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashierVault $vault;

    private Currency $lyd;

    private Currency $usd;

    private VisaBank $bank;

    private VisaBankBranch $branch;

    private VisaSupplier $supplier;

    private MainVault $mainVault;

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

        $this->usd = Currency::query()->create([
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

        $this->mainVault = MainVault::query()->create([
            'branch_id' => $branch->id,
            'name' => 'الخزينة الرئيسية',
            'is_active' => true,
        ]);

        MainVaultBalance::query()->create([
            'main_vault_id' => $this->mainVault->id,
            'currency_id' => $this->usd->id,
            'opening_balance' => 100,
            'cost_price' => 7,
        ]);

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

        $this->supplier = new VisaSupplier;
        $this->supplier->name = 'بسام';
        $this->supplier->is_general = true;
        $this->supplier->save();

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

    public function test_purchase_of_an_empty_card_generates_a_unique_code_and_debits_the_cashier(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111111', 0, 100), $this->cashier);

        $this->assertMatchesRegularExpression('/^[A-Z]\d{3}$/', $card->code);
        $this->assertSame(VisaCardStage::New, $card->stage);
        $this->assertEqualsWithDelta(0, (float) $card->usd_balance, 0.001);
        $this->assertEqualsWithDelta(100, (float) $card->total_cost, 0.001);
        $this->assertEqualsWithDelta(100, (float) $card->paid_amount, 0.001);
        $this->assertSame(VisaCardSettlement::Cash, $card->purchase_settlement);
        $this->assertEqualsWithDelta(9900, $this->vaultLyd(), 0.001);
        $this->assertSame(1, $card->events()->count());
        $this->assertSame(1, VisaSupplierVoucher::query()->where('visa_card_id', $card->id)->count());
        $this->assertSame(0, VisaSupplierBalance::query()->count());
    }

    public function test_known_supplier_can_pay_partial_cash_and_general_must_pay_full(): void
    {
        $known = new VisaSupplier;
        $known->name = 'مورد معروف';
        $known->phone = '0922222222';
        $known->is_general = false;
        $known->save();

        $card = VisaCardService::purchase($this->payload('4111111111111188', 0, 100, [
            'visa_supplier_id' => $known->id,
            'paid_amount' => 40,
            'settlement' => VisaCardSettlement::Cash->value,
        ]), $this->cashier);

        $this->assertEqualsWithDelta(40, (float) $card->paid_amount, 0.001);
        $this->assertEqualsWithDelta(100, (float) $card->purchase_price, 0.001);
        $this->assertEqualsWithDelta(100, (float) $card->total_cost, 0.001);
        $this->assertEqualsWithDelta(9960, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(60, (float) VisaSupplierBalanceLedger::currentLyd((int) $known->id), 0.001);
        $this->assertTrue(VisaSupplierVoucher::query()->where('visa_card_id', $card->id)->exists());

        try {
            VisaCardService::purchase($this->payload('4111111111111187', 0, 100, [
                'visa_supplier_id' => $known->id,
                'paid_amount' => 150,
            ]), $this->cashier);
            $this->fail('توقع رفض مدفوع أكبر من ثمن البطاقة.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('paid_amount', $exception->errors());
        }

        $bankPaid = VisaCardService::purchase($this->payload('4111111111111186', 0, 80, [
            'visa_supplier_id' => $known->id,
            'paid_amount' => 80,
            'settlement' => VisaCardSettlement::Bank->value,
            'bank_account_id' => $this->localBank->id,
        ]), $this->cashier);

        $this->assertSame(VisaCardSettlement::Bank, $bankPaid->purchase_settlement);
        $this->assertEqualsWithDelta(420, $this->bankLyd(), 0.001);
        $this->assertEqualsWithDelta(9960, $this->vaultLyd(), 0.001);
    }

    public function test_empty_card_passes_matching_reservation_and_deposit(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111112', 0, 100), $this->cashier);

        $matched = VisaCardService::match($card, ['lyd_amount' => 20, 'event_date' => now()->toDateString()], $this->cashier);
        $this->assertSame(VisaCardStage::Matching, $matched->stage);
        $this->assertEqualsWithDelta(120, (float) $matched->total_cost, 0.001);
        $this->assertEqualsWithDelta(9880, $this->vaultLyd(), 0.001);

        $reserved = VisaCardService::reserve($matched, ['lyd_amount' => 30, 'event_date' => now()->toDateString()], $this->cashier);
        $this->assertSame(VisaCardStage::Reserved, $reserved->stage);
        $this->assertEqualsWithDelta(150, (float) $reserved->total_cost, 0.001);

        $deposited = VisaCardService::deposit($reserved, [
            'lyd_amount' => 200,
            'usd_amount' => 50,
            'settlement' => VisaCardSettlement::Cash->value,
            'event_date' => now()->toDateString(),
        ], $this->cashier);

        $this->assertSame(VisaCardStage::Deposited, $deposited->stage);
        $this->assertEqualsWithDelta(350, (float) $deposited->total_cost, 0.001);
        $this->assertEqualsWithDelta(50, (float) $deposited->usd_balance, 0.001);
        $this->assertEqualsWithDelta(9650, $this->vaultLyd(), 0.001);
        $this->assertSame(4, $deposited->events()->count());
    }

    public function test_delivery_date_marks_card_as_delivered_to_holder(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111199', 0, 100), $this->cashier);

        $this->assertFalse($card->isDelivered());
        $this->assertSame('لم تسلم', $card->deliveryStatusLabel());

        $card->delivered_at = now()->toDateString();
        $card->save();

        $card->refresh();
        $this->assertTrue($card->isDelivered());
        $this->assertStringContainsString('مسلمة بتاريخ', $card->deliveryStatusLabel());
    }

    public function test_lost_fee_can_be_charged_at_any_stage_without_changing_stage(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111197', 0, 100), $this->cashier);
        $this->assertSame(VisaCardStage::New, $card->stage);

        $afterNew = VisaCardService::chargeLostFee($card, [
            'lyd_amount' => 25,
            'event_date' => now()->toDateString(),
        ], $this->cashier);

        $this->assertSame(VisaCardStage::New, $afterNew->stage);
        $this->assertEqualsWithDelta(125, (float) $afterNew->total_cost, 0.001);
        $this->assertEqualsWithDelta(9875, $this->vaultLyd(), 0.001);
        $this->assertTrue($afterNew->events()->where('type', VisaCardEventType::LostFee->value)->exists());

        $matched = VisaCardService::match($afterNew, ['lyd_amount' => 0, 'event_date' => now()->toDateString()], $this->cashier);
        $afterMatch = VisaCardService::chargeLostFee($matched, [
            'lyd_amount' => 10,
            'event_date' => now()->toDateString(),
        ], $this->cashier);

        $this->assertSame(VisaCardStage::Matching, $afterMatch->stage);
        $this->assertEqualsWithDelta(135, (float) $afterMatch->total_cost, 0.001);
        $this->assertEqualsWithDelta(9865, $this->vaultLyd(), 0.001);

        $sold = VisaCardService::sell($afterMatch, [
            'sold_to' => 'خالد',
            'sale_price' => 200,
            'settlement' => VisaCardSettlement::Cash->value,
        ], $this->cashier);
        $afterSale = VisaCardService::chargeLostFee($sold, [
            'lyd_amount' => 5,
            'event_date' => now()->toDateString(),
        ], $this->cashier);

        $this->assertSame(VisaCardStage::Sold, $afterSale->stage);
        $this->assertEqualsWithDelta(140, (float) $afterSale->total_cost, 0.001);
    }

    public function test_returned_card_is_delivered_and_blocks_further_operations(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111198', 50, 400), $this->cashier);

        $card->returned_at = now()->toDateString();
        $card->delivered_at = $card->delivered_at ?? $card->returned_at;
        $card->save();
        $card->refresh();

        $this->assertTrue($card->isReturned());
        $this->assertTrue($card->isDelivered());
        $this->assertTrue($card->blocksOperations());
        $this->assertFalse($card->canSell());
        $this->assertFalse($card->canWithdraw());
        $this->assertStringContainsString('مرجعة بتاريخ', $card->deliveryStatusLabel());

        try {
            VisaCardService::sell($card, [
                'sold_to' => 'خالد',
                'sale_price' => 500,
                'settlement' => VisaCardSettlement::Cash->value,
            ], $this->cashier);
            $this->fail('توقع رفض بيع بطاقة مرجعة.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stage', $exception->errors());
            $this->assertStringContainsString('مرجعة', (string) $exception->errors()['stage'][0]);
        }
    }

    public function test_loaded_purchase_skips_filling_and_can_be_sold(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111113', 80, 800), $this->cashier);

        $this->assertSame(VisaCardStage::Loaded, $card->stage);
        $this->assertEqualsWithDelta(80, (float) $card->usd_balance, 0.001);
        $this->assertEqualsWithDelta(9200, $this->vaultLyd(), 0.001);

        try {
            VisaCardService::match($card, ['lyd_amount' => 0], $this->cashier);
            $this->fail('توقع رفض مطابقة بطاقة مشتراة برصيد.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stage', $exception->errors());
        }

        $sold = VisaCardService::sell($card, [
            'sold_to' => 'خالد',
            'sale_price' => 900,
            'settlement' => VisaCardSettlement::Cash->value,
        ], $this->cashier);

        $this->assertSame(VisaCardStage::Sold, $sold->stage);
        $this->assertEqualsWithDelta(100, (float) $sold->profit, 0.001);
        $this->assertEqualsWithDelta(10100, $this->vaultLyd(), 0.001);
    }

    public function test_withdrawal_adds_net_usd_to_the_main_vault_at_weighted_average_cost(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111114', 50, 400), $this->cashier);
        $withdrawn = VisaCardService::withdraw($card, ['commission' => 2], $this->cashier);

        $this->assertSame(VisaCardStage::Withdrawn, $withdrawn->stage);
        $this->assertEqualsWithDelta(0, (float) $withdrawn->usd_balance, 0.001);
        $this->assertEqualsWithDelta(48, (float) $withdrawn->withdraw_net, 0.001);

        $expectedUnit = 400 / 48;
        $expectedCost = ((100 * 7) + (48 * $expectedUnit)) / 148;
        $balance = MainVaultBalance::query()
            ->where('main_vault_id', $this->mainVault->id)
            ->where('currency_id', $this->usd->id)
            ->first();

        $this->assertEqualsWithDelta(148, (float) $balance?->current_balance, 0.001);
        $this->assertEqualsWithDelta($expectedCost, (float) $balance?->cost_price, 0.0001);
        $this->assertEqualsWithDelta(9600, $this->vaultLyd(), 0.001);
    }

    public function test_deposit_from_local_bank_and_sale_at_an_early_stage(): void
    {
        $card = VisaCardService::purchase($this->payload('4111111111111115', 0, 50), $this->cashier);
        VisaCardService::match($card, ['lyd_amount' => 0], $this->cashier);
        $reserved = VisaCardService::reserve($card->fresh(), ['lyd_amount' => 10], $this->cashier);

        VisaCardService::deposit($reserved, [
            'lyd_amount' => 100,
            'usd_amount' => 20,
            'settlement' => VisaCardSettlement::Bank->value,
            'bank_account_id' => $this->localBank->id,
        ], $this->cashier);

        $this->assertEqualsWithDelta(400, $this->bankLyd(), 0.001);
        $this->assertEqualsWithDelta(9940, $this->vaultLyd(), 0.001);

        $empty = VisaCardService::purchase($this->payload('4111111111111116', 0, 40), $this->cashier);
        $sold = VisaCardService::sell($empty, [
            'sold_to' => 'سامي',
            'sale_price' => 55,
            'settlement' => VisaCardSettlement::Cash->value,
        ], $this->cashier);

        $this->assertSame(VisaCardStage::Sold, $sold->stage);
        $this->assertEqualsWithDelta(15, (float) $sold->profit, 0.001);
    }

    public function test_phone_is_bound_to_the_national_id(): void
    {
        VisaCardService::purchase($this->payload('4111111111111117', 0, 10, [
            'national_id' => '1199001000',
            'holder_phone' => '0911111111',
            'holder_name' => 'علي',
        ]), $this->cashier);

        $this->assertSame(1, VisaCardHolder::query()->count());

        try {
            VisaCardService::purchase($this->payload('4111111111111118', 0, 10, [
                'national_id' => '1199002000',
                'holder_phone' => '0911111111',
                'holder_name' => 'سالم',
            ]), $this->cashier);
            $this->fail('توقع رفض هاتف مربوط برقم وطني آخر.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('holder_phone', $exception->errors());
        }

        $second = VisaCardService::purchase($this->payload('4111111111111119', 0, 10, [
            'national_id' => '1199001000',
            'holder_phone' => '0922222222',
            'holder_name' => 'علي المحدث',
        ]), $this->cashier);

        $this->assertSame('علي المحدث', $second->holder_name);
        $this->assertSame('0922222222', VisaCardHolder::query()->where('national_id', '1199001000')->value('phone'));
        $this->assertSame(1, VisaCardHolder::query()->count());
    }

    public function test_duplicate_card_number_and_non_cashier_are_rejected(): void
    {
        VisaCardService::purchase($this->payload('4111111111111120', 0, 10), $this->cashier);

        try {
            VisaCardService::purchase($this->payload('4111111111111120', 0, 10), $this->cashier);
            $this->fail('توقع رفض رقم بطاقة مكرر.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('card_number', $exception->errors());
        }

        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);

        try {
            VisaCardService::purchase($this->payload('4111111111111121', 0, 10), $manager);
            $this->fail('توقع رفض غير الصراف.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stage', $exception->errors());
        }
    }

    public function test_insufficient_cashier_balance_does_not_create_a_card(): void
    {
        CashierVaultBalance::query()
            ->where('cashier_vault_id', $this->vault->id)
            ->update(['current_balance' => 5]);

        try {
            VisaCardService::purchase($this->payload('4111111111111122', 0, 50), $this->cashier);
            $this->fail('توقع رفض الشراء فوق رصيد العهدة.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('paid_amount', $exception->errors());
        }

        $this->assertSame(0, VisaCard::query()->count());
        $this->assertEqualsWithDelta(5, $this->vaultLyd(), 0.001);
    }

    public function test_cannot_withdraw_an_empty_card_or_after_sale(): void
    {
        $empty = VisaCardService::purchase($this->payload('4111111111111123', 0, 10), $this->cashier);

        try {
            VisaCardService::withdraw($empty, ['commission' => 0], $this->cashier);
            $this->fail('توقع رفض سحب بطاقة بلا دولار.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('commission', $exception->errors());
        }

        $loaded = VisaCardService::purchase($this->payload('4111111111111124', 10, 70), $this->cashier);
        VisaCardService::sell($loaded, [
            'sold_to' => 'نادر',
            'sale_price' => 80,
            'settlement' => VisaCardSettlement::Cash->value,
        ], $this->cashier);

        try {
            VisaCardService::withdraw($loaded->fresh(), ['commission' => 0], $this->cashier);
            $this->fail('توقع رفض سحب بطاقة مباعة.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stage', $exception->errors());
        }
    }

    public function test_branch_must_belong_to_the_selected_bank(): void
    {
        $other = VisaBank::query()->create([
            'name' => 'مصرف آخر',
            'is_active' => true,
        ]);
        $foreign = VisaBankBranch::query()->create([
            'visa_bank_id' => $other->id,
            'name' => 'بنغازي',
        ]);

        try {
            VisaCardService::purchase($this->payload('4111111111111199', 0, 10, [
                'visa_bank_branch_id' => $foreign->id,
            ]), $this->cashier);
            $this->fail('توقع رفض فرع لا يتبع المصرف.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('visa_bank_branch_id', $exception->errors());
        }

        $this->assertSame(0, VisaCard::query()->count());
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
            'visa_supplier_id' => $this->supplier->id,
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

        Schema::create('main_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained('branches');
            $table->string('name');
            $table->boolean('is_active')->default(true);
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
