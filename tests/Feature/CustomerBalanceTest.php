<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\CustomerBalance;
use App\Models\User;
use App\Support\OpeningPhase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('branch_mode', 16)->default('single');
            $table->boolean('opening_phase')->default(true);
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
    }

    public function test_customer_carried_balance_is_open_during_the_opening_phase_and_locked_after_it(): void
    {
        CompanySetting::query()->create([
            'branch_mode' => 'single',
            'opening_phase' => true,
        ]);
        Branch::query()->create(['name' => 'الفرع الرئيسي', 'is_active' => true]);

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);
        $general = User::factory()->create([
            'role' => UserRole::SupperAdmin,
            'company' => 'sqlite',
        ]);
        $programmer = User::factory()->create([
            'role' => UserRole::Prog,
            'company' => 'sqlite',
        ]);

        $currencyId = DB::table('currencies')->insertGetId([
            'code' => 'LYD',
            'name' => 'دينار',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $customer = Customer::query()->create([
            'name' => 'أحمد',
            'is_general' => false,
        ]);

        $this->actingAs($admin);
        $this->assertTrue(OpeningPhase::canEditOpeningBalances());

        $balance = CustomerBalance::query()->create([
            'customer_id' => $customer->id,
            'currency_id' => $currencyId,
            'opening_balance' => -25,
        ]);

        $this->assertEquals(-25.0, (float) $balance->current_balance);
        $customer->load('balances.currency');
        $summary = CustomerResource::balancesSummary($customer);
        $this->assertStringContainsString('-25.000', $summary);
        $this->assertStringContainsString('color:#dc2626', $summary);

        $balance->current_balance = 4;
        $balance->save();
        $balance->refresh();
        $this->assertEquals(4.0, (float) $balance->current_balance);
        $this->assertEquals(-25.0, (float) $balance->opening_balance);
        $customer->unsetRelation('balances');
        $customer->load('balances.currency');
        $positiveSummary = CustomerResource::balancesSummary($customer);
        $this->assertStringContainsString('4.000', $positiveSummary);
        $this->assertStringNotContainsString('color:#dc2626', $positiveSummary);

        $balance->opening_balance = 10;
        $balance->save();
        $balance->refresh();
        $this->assertEquals(10.0, (float) $balance->opening_balance);
        $this->assertEquals(39.0, (float) $balance->current_balance);

        $this->actingAs($general);
        OpeningPhase::close($general);

        $this->actingAs($programmer);
        $balance->opening_balance = 80;
        $balance->save();
        $balance->refresh();
        $this->assertEquals(10.0, (float) $balance->opening_balance);
        $this->assertEquals(39.0, (float) $balance->current_balance);

        $generalCustomer = new Customer;
        $generalCustomer->name = 'عام';
        $generalCustomer->is_general = true;
        $generalCustomer->save();

        try {
            CustomerBalance::query()->create([
                'customer_id' => $generalCustomer->id,
                'currency_id' => $currencyId,
                'opening_balance' => 5,
            ]);
            $this->fail('الزبون العام لا يُفتح له رصيد.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('الزبون العام', collect($exception->errors())->flatten()->first());
        }
    }

    public function test_customer_create_after_the_opening_phase_keeps_only_identity_fields_and_stores_zero_lyd(): void
    {
        CompanySetting::query()->create([
            'branch_mode' => 'single',
            'opening_phase' => true,
        ]);
        Branch::query()->create(['name' => 'الفرع الرئيسي', 'is_active' => true]);

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
        ]);
        $general = User::factory()->create([
            'role' => UserRole::SupperAdmin,
            'company' => 'sqlite',
        ]);

        $lydId = DB::table('currencies')->insertGetId([
            'code' => 'LYD',
            'name' => 'دينار ليبي',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $usdId = DB::table('currencies')->insertGetId([
            'code' => 'USD',
            'name' => 'دولار',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateCustomer::class)
            ->assertFormFieldVisible('balances')
            ->fillForm([
                'name' => 'أثناء المرحلة',
                'phone' => '092',
                'balances' => [
                    [
                        'currency_id' => $usdId,
                        'opening_balance' => 5,
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $duringPhase = Customer::query()->where('name', 'أثناء المرحلة')->first();
        $this->assertNotNull($duringPhase);
        $this->assertSame(1, $duringPhase->balances()->count());
        $this->assertSame((int) $usdId, (int) $duringPhase->balances()->value('currency_id'));

        $this->actingAs($general);
        OpeningPhase::close($general);
        $this->actingAs($admin);

        Livewire::test(CreateCustomer::class)
            ->assertFormFieldHidden('balances')
            ->fillForm([
                'name' => 'سالم',
                'phone' => '0910000000',
                'notes' => 'ملاحظة',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::query()->where('name', 'سالم')->first();
        $this->assertNotNull($customer);
        $this->assertSame('0910000000', $customer->phone);
        $this->assertSame('ملاحظة', $customer->notes);
        $this->assertSame(1, $customer->balances()->count());

        $balance = $customer->balances()->first();
        $this->assertSame((int) $lydId, (int) $balance->currency_id);
        $this->assertEquals(0.0, (float) $balance->opening_balance);
        $this->assertEquals(0.0, (float) $balance->current_balance);
    }
}
