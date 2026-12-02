<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CashierVoucherAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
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
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function test_the_cashier_can_open_receipt_and_payment_vouchers(): void
    {
        $cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
        ]);
        $manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);

        $this->actingAs($cashier);
        $this->assertTrue(VoucherResource::canAccess());
        $this->assertNull(VoucherResource::getNavigationGroup());

        Livewire::test(ListVouchers::class)
            ->assertSuccessful()
            ->assertSee('إيصالات القبض والدفع');

        Livewire::test(CreateVoucher::class)
            ->assertSuccessful()
            ->assertSee('قبض')
            ->assertSee('دفع')
            ->assertSee('المبلغ بالدينار')
            ->assertDontSee('المقابل بالدينار');

        $this->actingAs($manager);
        $this->assertTrue(VoucherResource::canAccess());
        $this->assertSame('الزبائن', VoucherResource::getNavigationGroup());
    }
}
