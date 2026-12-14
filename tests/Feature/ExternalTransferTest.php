<?php

namespace Tests\Feature;

use App\Enums\BankAccountType;
use App\Enums\BranchMode;
use App\Enums\IncomingCommission;
use App\Enums\InternalTransferDirection;
use App\Enums\InternalTransferSettlement;
use App\Enums\InternalTransferStatus;
use App\Enums\OutgoingCommission;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\CompanySetting;
use App\Models\Currency;
use App\Models\ExternalOffice;
use App\Models\ExternalOfficeBalance;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\ExternalTransferService;
use App\Support\TransferReference;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExternalTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashierVault $vault;

    private Currency $lyd;

    private Currency $usd;

    private ExternalOffice $office;

    private BankAccount $bank;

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

        $balance = new CashierVaultBalance;
        $balance->cashier_vault_id = $this->vault->id;
        $balance->currency_id = $this->lyd->id;
        $balance->current_balance = '10000.000';
        $balance->save();

        WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
        ]);

        $this->office = ExternalOffice::query()->create([
            'name' => 'مكتب إسطنبول',
            'is_active' => true,
        ]);

        $localBank = LocalBank::query()->create([
            'name' => 'مصرف محلي',
            'is_active' => true,
        ]);
        $localBranch = LocalBankBranch::query()->create([
            'local_bank_id' => $localBank->id,
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
        ]);
        $this->bank = BankAccount::query()->create([
            'local_bank_branch_id' => $localBranch->id,
            'account_number' => 'LOC-1',
            'type' => BankAccountType::Local,
            'is_active' => true,
        ]);

        BankAccountBalance::query()->create([
            'bank_account_id' => $this->bank->id,
            'currency_id' => $this->lyd->id,
            'opening_balance' => 20,
        ]);

        $this->actingAs($this->cashier);
    }

    public function test_incoming_pays_lyd_from_the_cashier_and_credits_the_office_currency(): void
    {
        $deducted = ExternalTransferService::post($this->incoming(100, 10, 50, IncomingCommission::Deducted), $this->cashier);

        $this->assertSame(InternalTransferStatus::Delivered, $deducted->status);
        $this->assertEqualsWithDelta(1000, (float) $deducted->lyd_amount, 0.001);
        $this->assertEqualsWithDelta(50, (float) $deducted->profit, 0.001);
        $this->assertEqualsWithDelta(950, (float) $deducted->cash_amount, 0.001);
        $this->assertEqualsWithDelta(100, (float) $deducted->office_amount, 0.001);
        $this->assertEqualsWithDelta(9050, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(100, $this->officeUsd(), 0.001);

        $prepaid = ExternalTransferService::post($this->incoming(40, 10, 20, IncomingCommission::Prepaid), $this->cashier);

        $this->assertEqualsWithDelta(400, (float) $prepaid->lyd_amount, 0.001);
        $this->assertEqualsWithDelta(400, (float) $prepaid->cash_amount, 0.001);
        $this->assertEqualsWithDelta(42, (float) $prepaid->office_amount, 0.001);
        $this->assertEqualsWithDelta(20, (float) $prepaid->profit, 0.001);
        $this->assertEqualsWithDelta(8650, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(142, $this->officeUsd(), 0.001);
    }

    public function test_outgoing_cash_hits_the_vault_now_and_the_office_when_received(): void
    {
        $pending = ExternalTransferService::post($this->outgoing(80, 10, 40, OutgoingCommission::Deducted, InternalTransferSettlement::Cash), $this->cashier);

        $this->assertSame(TransferReference::prefix('F').'1', $pending->reference);

        $this->assertSame(InternalTransferStatus::Pending, $pending->status);
        $this->assertEqualsWithDelta(800, (float) $pending->lyd_amount, 0.001);
        $this->assertEqualsWithDelta(800, (float) $pending->cash_amount, 0.001);
        $this->assertEqualsWithDelta(-76, (float) $pending->office_amount, 0.001);
        $this->assertEqualsWithDelta(40, (float) $pending->profit, 0.001);
        $this->assertEqualsWithDelta(10800, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(0, $this->officeUsd(), 0.001);

        $received = ExternalTransferService::receive($pending, $this->cashier);

        $this->assertSame(InternalTransferStatus::Received, $received->status);
        $this->assertEqualsWithDelta(10800, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(-76, $this->officeUsd(), 0.001);

        ExternalTransferService::cancel($received, $this->cashier);

        $this->assertSame(InternalTransferStatus::Cancelled, $received->fresh()->status);
        $this->assertEqualsWithDelta(10000, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(0, $this->officeUsd(), 0.001);
        $this->assertTrue($received->dailyMovements()->where('kind', 'external_transfer_cancel')->exists());
    }

    public function test_outgoing_bank_and_cancellation_keep_the_office_balance_until_receipt(): void
    {
        $pending = ExternalTransferService::post($this->outgoing(50, 10, 50, OutgoingCommission::Added, InternalTransferSettlement::Bank), $this->cashier);

        $this->assertEqualsWithDelta(550, (float) $pending->cash_amount, 0.001);
        $this->assertEqualsWithDelta(50, (float) $pending->profit, 0.001);
        $this->assertEqualsWithDelta(570, $this->bankLyd(), 0.001);
        $this->assertEqualsWithDelta(10000, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(0, $this->officeUsd(), 0.001);

        ExternalTransferService::receive($pending, $this->cashier);

        $this->assertEqualsWithDelta(-50, $this->officeUsd(), 0.001);
        $this->assertEqualsWithDelta(570, $this->bankLyd(), 0.001);

        $cancellable = ExternalTransferService::post($this->outgoing(30, 10, 0, OutgoingCommission::Deducted, InternalTransferSettlement::Cash), $this->cashier);

        $this->assertEqualsWithDelta(10300, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(-50, $this->officeUsd(), 0.001);

        ExternalTransferService::cancel($cancellable, $this->cashier);

        $this->assertEqualsWithDelta(10000, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(-50, $this->officeUsd(), 0.001);
    }

    public function test_incoming_without_enough_custody_does_not_change_the_office(): void
    {
        CashierVaultBalance::query()
            ->where('cashier_vault_id', $this->vault->id)
            ->update(['current_balance' => 10]);

        try {
            ExternalTransferService::post($this->incoming(100, 10, 0, IncomingCommission::Deducted), $this->cashier);
            $this->fail('توقع رفض التسليم فوق رصيد العهدة.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $this->assertEqualsWithDelta(10, $this->vaultLyd(), 0.001);
        $this->assertEqualsWithDelta(0, $this->officeUsd(), 0.001);

        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);

        try {
            ExternalTransferService::post($this->incoming(1, 10, 0, IncomingCommission::Deducted), $manager);
            $this->fail('توقع رفض غير الصراف.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('direction', $exception->errors());
        }
    }

    public function test_lyd_is_rejected_as_transfer_currency(): void
    {
        try {
            ExternalTransferService::post(array_merge($this->incoming(10, 10, 0, IncomingCommission::Deducted), [
                'currency_id' => $this->lyd->id,
            ]), $this->cashier);
            $this->fail('توقع رفض الدينار كعملة حوالة خارجية.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('currency_id', $exception->errors());
        }

        $this->assertEqualsWithDelta(10000, $this->vaultLyd(), 0.001);
        $this->assertSame(0, ExternalOfficeBalance::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function incoming(float $amount, float $rate, float $commission, IncomingCommission $type): array
    {
        return [
            'direction' => InternalTransferDirection::Incoming->value,
            'external_office_id' => $this->office->id,
            'currency_id' => $this->usd->id,
            'rate' => $rate,
            'reference' => 'وارد-'.$amount,
            'sender_name' => 'أحمد',
            'sender_phone' => '0910000000',
            'sender_identity' => 'A-12',
            'amount' => $amount,
            'commission' => $commission,
            'commission_type' => $type->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function outgoing(float $amount, float $rate, float $commission, OutgoingCommission $type, InternalTransferSettlement $settlement): array
    {
        return [
            'direction' => InternalTransferDirection::Outgoing->value,
            'external_office_id' => $this->office->id,
            'currency_id' => $this->usd->id,
            'rate' => $rate,
            'reference' => 'صادر-'.$amount,
            'sender_name' => 'سالم',
            'sender_phone' => '0920000000',
            'sender_identity' => 'B-9',
            'amount' => $amount,
            'commission' => $commission,
            'commission_type' => $type->value,
            'settlement' => $settlement->value,
            'bank_account_id' => $this->bank->id,
            'recipient_name' => 'خالد',
            'recipient_identity' => 'C-3',
            'recipient_phone' => '0930000000',
        ];
    }

    private function vaultLyd(): float
    {
        return (float) CashierVaultBalance::query()
            ->where('cashier_vault_id', $this->vault->id)
            ->where('currency_id', $this->lyd->id)
            ->value('current_balance');
    }

    private function officeUsd(): float
    {
        return (float) (ExternalOfficeBalance::query()
            ->where('external_office_id', $this->office->id)
            ->where('currency_id', $this->usd->id)
            ->value('balance') ?? 0);
    }

    private function bankLyd(): float
    {
        return (float) BankAccountBalance::query()
            ->where('bank_account_id', $this->bank->id)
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

        Schema::create('external_offices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('external_office_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('external_office_id')->constrained('external_offices')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
            $table->unique(['external_office_id', 'currency_id']);
        });

        Schema::create('external_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_day_id')->constrained('work_days');
            $table->foreignId('external_office_id')->constrained('external_offices');
            $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->string('direction', 16);
            $table->string('status', 16);
            $table->string('reference', 255);
            $table->string('sender_name');
            $table->string('sender_phone', 30);
            $table->string('sender_identity', 255)->nullable();
            $table->decimal('amount', 18, 3);
            $table->decimal('rate', 18, 6);
            $table->decimal('lyd_amount', 18, 3);
            $table->decimal('commission', 18, 3);
            $table->string('commission_type', 16);
            $table->decimal('cash_amount', 18, 3);
            $table->decimal('office_amount', 18, 3);
            $table->decimal('profit', 18, 3);
            $table->string('settlement', 16)->nullable();
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_identity', 255)->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });

        $this->createDailyMovementTables();
    }
}
