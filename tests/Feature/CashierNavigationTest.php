<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\CustomerMovementReport;
use App\Filament\Resources\Cities\CityResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\ExchangeDeals\ExchangeDealResource;
use App\Filament\Resources\ExternalTransfers\ExternalTransferResource;
use App\Filament\Resources\InternalTransfers\InternalTransferResource;
use App\Filament\Resources\VisaBanks\VisaBankResource;
use App\Filament\Resources\VisaCards\VisaCardResource;
use App\Filament\Resources\VisaSuppliers\VisaSupplierResource;
use App\Filament\Resources\VisaSupplierVouchers\VisaSupplierVoucherResource;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashierNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_cashier_sidebar_lists_operations_then_visa_then_reports_then_data_lists(): void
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

        $this->assertNull(ExchangeDealResource::getNavigationGroup());
        $this->assertNull(InternalTransferResource::getNavigationGroup());
        $this->assertNull(ExternalTransferResource::getNavigationGroup());
        $this->assertNull(VoucherResource::getNavigationGroup());
        $this->assertSame(1, ExchangeDealResource::getNavigationSort());
        $this->assertSame(2, InternalTransferResource::getNavigationSort());
        $this->assertSame(3, ExternalTransferResource::getNavigationSort());
        $this->assertSame(8, VoucherResource::getNavigationSort());

        $this->assertSame('الفيزا', VisaCardResource::getNavigationGroup());
        $this->assertSame('الفيزا', VisaSupplierVoucherResource::getNavigationGroup());
        $this->assertSame('الفيزا', VisaSupplierResource::getNavigationGroup());
        $this->assertSame('الفيزا', VisaBankResource::getNavigationGroup());
        $this->assertSame(4, VisaCardResource::getNavigationSort());
        $this->assertSame(5, VisaSupplierVoucherResource::getNavigationSort());
        $this->assertSame(6, VisaSupplierResource::getNavigationSort());
        $this->assertSame(7, VisaBankResource::getNavigationSort());

        $this->assertSame('التقارير', CustomerMovementReport::getNavigationGroup());
        $this->assertSame(10, CustomerMovementReport::getNavigationSort());
        $this->assertSame('قوائم البيانات', CustomerResource::getNavigationGroup());
        $this->assertSame(21, CustomerResource::getNavigationSort());
        $this->assertSame('قوائم البيانات', CityResource::getNavigationGroup());
        $this->assertGreaterThan(
            CustomerMovementReport::getNavigationSort(),
            CustomerResource::getNavigationSort(),
        );

        $this->actingAs($manager);
        $this->assertSame('الفيزا', VisaCardResource::getNavigationGroup());
        $this->assertSame('الفيزا', VisaSupplierVoucherResource::getNavigationGroup());
        $this->assertSame('الفيزا', VisaSupplierResource::getNavigationGroup());
        $this->assertSame('الفيزا', VisaBankResource::getNavigationGroup());
        $this->assertSame(1, VisaCardResource::getNavigationSort());
        $this->assertSame('الزبائن', CustomerResource::getNavigationGroup());
    }
}
