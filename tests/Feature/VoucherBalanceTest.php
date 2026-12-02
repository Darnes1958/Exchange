<?php

namespace Tests\Feature;

use App\Enums\VoucherType;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerBalance;
use App\Models\Voucher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VoucherBalanceTest extends TestCase
{
    use RefreshDatabase;

    private Currency $lyd;

    private Currency $usd;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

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

        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_general')->default(false);
            $table->timestamps();
        });

        Schema::create('customer_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
            $table->unique(['customer_id', 'currency_id']);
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
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $this->lyd = Currency::query()->create([
            'code' => 'LYD',
            'name' => 'دينار ليبي',
            'is_active' => true,
        ]);
        $this->usd = Currency::query()->create([
            'code' => 'USD',
            'name' => 'دولار',
            'is_active' => true,
        ]);
        $this->customer = new Customer;
        $this->customer->forceFill([
            'name' => 'أحمد',
            'is_general' => false,
        ])->save();
    }

    public function test_manual_vouchers_are_always_in_libyan_dinar(): void
    {
        $voucher = $this->voucher(VoucherType::Receipt, 10);

        $this->assertSame($this->lyd->id, (int) $voucher->currency_id);
        $this->assertEqualsWithDelta(1, (float) $voucher->rate, 0.000001);
        $this->assertEqualsWithDelta(10, (float) $voucher->lyd_amount, 0.001);
        $this->assertEqualsWithDelta(-10, $this->balance(), 0.001);
        $this->assertSame(1, CustomerBalance::query()->where('customer_id', $this->customer->id)->count());
        $this->assertSame($this->lyd->id, (int) CustomerBalance::query()->value('currency_id'));

        $forced = $this->voucher(VoucherType::Receipt, 20, $this->usd->id, 5.5);
        $this->assertSame($this->lyd->id, (int) $forced->currency_id);
        $this->assertEqualsWithDelta(1, (float) $forced->rate, 0.000001);
        $this->assertEqualsWithDelta(20, (float) $forced->lyd_amount, 0.001);
        $this->assertEqualsWithDelta(-30, $this->balance(), 0.001);

        $voucher->fill(['amount' => 4])->save();
        $this->assertEqualsWithDelta(4, (float) $voucher->fresh()->lyd_amount, 0.001);
        $this->assertEqualsWithDelta(-24, $this->balance(), 0.001);

        $voucher->fill(['type' => VoucherType::Payment])->save();
        $this->assertEqualsWithDelta(-16, $this->balance(), 0.001);

        $forced->delete();
        $voucher->delete();
        $this->assertEqualsWithDelta(0, $this->balance(), 0.001);

        $general = new Customer;
        $general->forceFill([
            'name' => 'عام',
            'is_general' => true,
        ])->save();

        Voucher::query()->create([
            'type' => VoucherType::Receipt,
            'customer_id' => $general->id,
            'amount' => 10,
            'voucher_date' => now()->toDateString(),
        ]);

        $this->assertSame(0, CustomerBalance::query()->where('customer_id', $general->id)->count());

        try {
            Voucher::query()->create([
                'type' => VoucherType::Receipt,
                'customer_id' => $this->customer->id,
                'currency_id' => $this->usd->id,
                'amount' => 3,
                'rate' => 0,
                'exchange_deal_id' => 9,
                'voucher_date' => now()->toDateString(),
            ]);
            $this->fail('السعر الأجنبي مطلوب لإيصال مرتبط بعملية.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rate', $exception->errors());
        }
    }

    private function voucher(VoucherType $type, float $amount, ?int $currencyId = null, float $rate = 1): Voucher
    {
        return Voucher::query()->create(array_filter([
            'type' => $type,
            'customer_id' => $this->customer->id,
            'currency_id' => $currencyId,
            'amount' => $amount,
            'rate' => $currencyId ? $rate : null,
            'voucher_date' => now()->toDateString(),
        ], fn (mixed $value): bool => $value !== null));
    }

    private function balance(): float
    {
        return (float) CustomerBalance::query()
            ->where('customer_id', $this->customer->id)
            ->where('currency_id', $this->lyd->id)
            ->value('current_balance');
    }
}
