<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\MainVault;
use App\Models\MainVaultBalance;
use App\Models\User;
use App\Services\DailyCustodyService;
use App\Support\OpeningPhase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OpeningPhaseTest extends TestCase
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

        Schema::create('main_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('main_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('main_vault_id');
            $table->foreignId('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('opened_by_user_id')->nullable();
            $table->string('opened_by_name')->nullable();
            $table->unsignedBigInteger('closed_by_user_id')->nullable();
            $table->string('closed_by_name')->nullable();
            $table->timestamps();
        });
    }

    public function test_opening_phase_lets_company_users_match_balances_until_the_general_manager_closes_it(): void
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

        $this->actingAs($admin);
        $this->assertTrue(OpeningPhase::active());
        $this->assertTrue(OpeningPhase::canEditOpeningBalances());

        $currencyId = DB::table('currencies')->insertGetId([
            'code' => 'USD',
            'name' => 'دولار',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $vault = MainVault::query()->create([
            'name' => 'الخزينة الرئيسية',
            'is_active' => true,
        ]);
        $balance = MainVaultBalance::query()->create([
            'main_vault_id' => $vault->id,
            'currency_id' => $currencyId,
            'opening_balance' => 10,
            'cost_price' => 4,
        ]);

        $this->assertEquals(10.0, (float) $balance->opening_balance);
        $this->assertEquals(4.0, (float) $balance->cost_price);

        try {
            DailyCustodyService::open($admin);
            $this->fail('كان يجب إيقاف افتتاح العمل أثناء مرحلة الرصيد الإفتتاحي.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('الرصيد الإفتتاحي', collect($exception->errors())->flatten()->first());
        }

        try {
            OpeningPhase::close($admin);
            $this->fail('المدير لا ينهي مرحلة الرصيد الإفتتاحي.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('المدير العام', collect($exception->errors())->flatten()->first());
        }

        try {
            OpeningPhase::close($programmer);
            $this->fail('المبرمج لا ينهي مرحلة الرصيد الإفتتاحي.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('المدير العام', collect($exception->errors())->flatten()->first());
        }

        $this->actingAs($general);
        OpeningPhase::close($general);

        $this->assertFalse(OpeningPhase::active());
        $this->assertFalse(OpeningPhase::canEditOpeningBalances());

        DailyCustodyService::open($general);
        $this->assertSame(1, DB::table('work_days')->count());

        $this->actingAs($programmer);
        $balance->opening_balance = 50;
        $balance->cost_price = 9;
        $balance->save();
        $balance->refresh();

        $this->assertEquals(10.0, (float) $balance->opening_balance);
        $this->assertEquals(4.0, (float) $balance->cost_price);

        $balance->applyPurchaseCost(10, 6);
        $balance->setCurrentBalance(20);
        $balance->save();
        $balance->refresh();

        $this->assertEquals(5.0, (float) $balance->cost_price);
        $this->assertEquals(20.0, (float) $balance->current_balance);
        $this->assertEquals(10.0, (float) $balance->opening_balance);
    }
}
