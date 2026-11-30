<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ExternalAccount;
use App\Models\ExternalAccountBalance;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExternalAccountBalanceTest extends TestCase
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

        Schema::create('external_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('external_account_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('external_account_id')->constrained('external_accounts')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('external_bank_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('external_account_id')->constrained('external_accounts');
            $table->timestamps();
        });
    }

    public function test_cost_price_stays_with_the_balance_until_the_opening_balance_changes(): void
    {
        $currencyId = DB::table('currencies')->insertGetId([
            'code' => 'USD',
            'name' => 'دولار',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $account = ExternalAccount::query()->create([
            'name' => 'تركيا',
            'is_active' => true,
        ]);

        $balance = ExternalAccountBalance::query()->create([
            'external_account_id' => $account->id,
            'currency_id' => $currencyId,
            'opening_balance' => 100,
            'cost_price' => 4.5,
        ]);

        $this->assertEquals(100, (float) $balance->current_balance);
        $this->assertEquals(4.5, (float) $balance->cost_price);

        $balance->current_balance = 80;
        $balance->save();
        $balance->cost_price = 9;
        $balance->save();

        $balance->refresh();
        $this->assertEquals(80, (float) $balance->current_balance);
        $this->assertEquals(4.5, (float) $balance->cost_price);

        $balance->opening_balance = 120;
        $balance->cost_price = 6;
        $balance->save();
        $balance->refresh();

        $this->assertEquals(120, (float) $balance->opening_balance);
        $this->assertEquals(100, (float) $balance->current_balance);
        $this->assertEquals(6, (float) $balance->cost_price);

        $this->actingAs(User::factory()->create(['role' => UserRole::Cashier]));
        $balance->opening_balance = 10;
        $balance->cost_price = 2;
        $balance->save();
        $balance->refresh();

        $this->assertEquals(120, (float) $balance->opening_balance);
        $this->assertEquals(6, (float) $balance->cost_price);
    }
}
