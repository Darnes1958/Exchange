<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\ExternalOffice;
use App\Models\ExternalOfficeBalance;
use App\Models\TransferOffice;
use App\Models\User;
use App\Support\OpeningPhase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OfficeOpeningBalanceTest extends TestCase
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

        Schema::create('transfer_offices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('city')->nullable();
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('external_offices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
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
    }

    public function test_office_opening_balance_and_cost_lock_after_the_opening_phase(): void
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

        $usd = DB::table('currencies')->insertGetId([
            'code' => 'USD',
            'name' => 'دولار',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $lyd = DB::table('currencies')->insertGetId([
            'code' => 'LYD',
            'name' => 'دينار',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin);
        $this->assertTrue(OpeningPhase::canEditOpeningBalances());

        $internal = TransferOffice::query()->create([
            'name' => 'مكتب طرابلس',
            'city' => 'طرابلس',
            'opening_balance' => 100,
            'cost_price' => 1.5,
        ]);
        $this->assertEquals(100.0, (float) $internal->balance);

        $internal->balance = 80;
        $internal->cost_price = 9;
        $internal->save();
        $internal->refresh();
        $this->assertEquals(80.0, (float) $internal->balance);
        $this->assertEquals(1.5, (float) $internal->cost_price);

        $internal->opening_balance = 120;
        $internal->cost_price = 2;
        $internal->save();
        $internal->refresh();
        $this->assertEquals(120.0, (float) $internal->opening_balance);
        $this->assertEquals(100.0, (float) $internal->balance);
        $this->assertEquals(2.0, (float) $internal->cost_price);

        $external = ExternalOffice::query()->create([
            'name' => 'مكتب تونس',
            'is_active' => true,
        ]);
        $externalBalance = ExternalOfficeBalance::query()->create([
            'external_office_id' => $external->id,
            'currency_id' => $usd,
            'opening_balance' => 50,
            'cost_price' => 4.75,
        ]);
        $this->assertEquals(50.0, (float) $externalBalance->balance);

        $externalBalance->balance = 40;
        $externalBalance->save();
        $externalBalance->refresh();
        $this->assertEquals(40.0, (float) $externalBalance->balance);
        $this->assertEquals(4.75, (float) $externalBalance->cost_price);

        try {
            ExternalOfficeBalance::query()->create([
                'external_office_id' => $external->id,
                'currency_id' => $lyd,
                'opening_balance' => 10,
                'cost_price' => 1,
            ]);
            $this->fail('المكتب الخارجي لا يقبل الدينار.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('الأجنبية', collect($exception->errors())->flatten()->first());
        }

        $this->actingAs($general);
        OpeningPhase::close($general);

        $this->actingAs($programmer);
        $internal->opening_balance = 5;
        $internal->cost_price = 8;
        $internal->save();
        $internal->refresh();
        $this->assertEquals(120.0, (float) $internal->opening_balance);
        $this->assertEquals(2.0, (float) $internal->cost_price);
        $this->assertEquals(100.0, (float) $internal->balance);

        $externalBalance->opening_balance = 1;
        $externalBalance->cost_price = 9;
        $externalBalance->save();
        $externalBalance->refresh();
        $this->assertEquals(50.0, (float) $externalBalance->opening_balance);
        $this->assertEquals(4.75, (float) $externalBalance->cost_price);
        $this->assertEquals(40.0, (float) $externalBalance->balance);
    }
}
