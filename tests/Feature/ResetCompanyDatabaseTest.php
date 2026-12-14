<?php

namespace Tests\Feature;

use App\Support\CompanyDatabaseReset;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ResetCompanyDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private string $company = 'companytest';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.companytest' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge($this->company);
        $this->createCompanySchema();
    }

    public function test_reset_leaves_only_the_default_records(): void
    {
        $now = now();
        $db = DB::connection($this->company);

        $db->table('company_settings')->insert([
            'branch_mode' => 'multiple',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $db->table('branches')->insert([
            ['name' => 'فرع قديم', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'فرع آخر', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $db->table('customers')->insert([
            ['name' => 'خاص', 'phone' => '0910000000', 'notes' => null, 'is_general' => false, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'عام', 'phone' => '092', 'notes' => 'قديم', 'is_general' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $db->table('visa_suppliers')->insert([
            'name' => 'مورد آخر',
            'phone' => '091',
            'is_general' => false,
            'notes' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $db->table('countries')->insert([
            'name' => 'بلد زائد',
            'code' => 'XX',
            'sort_order' => 50,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $db->table('work_days')->insert([
            'work_date' => '2026-11-29',
            'status' => 'open',
            'opened_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $cashierId = DB::table('users')->insertGetId([
            'name' => 'رجب ادوال',
            'email' => 'cashier@example.test',
            'password' => 'secret',
            'role' => 'cashier',
            'company' => $this->company,
            'branch_id' => 99,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $blankCashierId = DB::table('users')->insertGetId([
            'name' => ' ',
            'email' => 'blank-cashier@example.test',
            'password' => 'secret',
            'role' => 'cashier',
            'company' => $this->company,
            'branch_id' => 99,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('users')->insert([
            [
                'name' => 'مدير الفرع',
                'email' => 'admin@example.test',
                'password' => 'secret',
                'role' => 'admin',
                'company' => $this->company,
                'branch_id' => 77,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'المبرمج',
                'email' => 'prog@example.test',
                'password' => 'secret',
                'role' => 'prog',
                'company' => $this->company,
                'branch_id' => 5,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'المدير العام',
                'email' => 'supper@example.test',
                'password' => 'secret',
                'role' => 'SupperAdmin',
                'company' => $this->company,
                'branch_id' => 5,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'صراف شركة أخرى',
                'email' => 'other@example.test',
                'password' => 'secret',
                'role' => 'cashier',
                'company' => 'other-company',
                'branch_id' => 8,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->artisan('exchange:reset', [
            'connection' => $this->company,
            '--force' => true,
        ])->assertSuccessful()
            ->expectsOutputToContain('رجب ادوال')
            ->expectsOutputToContain('زبون الفيزا: عام');

        $this->assertDefaults($cashierId, $blankCashierId);

        app(CompanyDatabaseReset::class)->reset($this->company);

        $this->assertDefaults($cashierId, $blankCashierId);
        $this->assertSame(6, DB::table('users')->count());
    }

    public function test_central_database_cannot_be_reset(): void
    {
        $this->expectException(RuntimeException::class);

        app(CompanyDatabaseReset::class)->reset((string) config('exchange.central_connection'));
    }

    private function assertDefaults(int $cashierId, int $blankCashierId): void
    {
        $db = DB::connection($this->company);

        $this->assertSame('single', $db->table('company_settings')->value('branch_mode'));
        $this->assertSame(['الفرع الرئيسي'], $db->table('branches')->orderBy('id')->pluck('name')->all());
        $branchId = (int) $db->table('branches')->value('id');

        $this->assertSame(['عام'], $db->table('customers')->pluck('name')->all());
        $this->assertNull($db->table('customers')->value('phone'));
        $this->assertTrue((bool) $db->table('customers')->value('is_general'));

        $this->assertSame(['عام'], $db->table('visa_suppliers')->pluck('name')->all());
        $this->assertTrue((bool) $db->table('visa_suppliers')->value('is_general'));

        $this->assertSame(['الخزينة الرئيسية'], $db->table('main_vaults')->pluck('name')->all());
        $this->assertSame($branchId, (int) $db->table('main_vaults')->value('branch_id'));
        $this->assertSame(7, $db->table('main_vault_balances')->count());
        $this->assertEquals(0, (float) $db->table('main_vault_balances')->max('current_balance'));
        $lydId = (int) $db->table('currencies')->where('code', 'LYD')->value('id');
        $this->assertEquals(1, (float) $db->table('currencies')->where('code', 'LYD')->value('buy_cash_rate'));
        $this->assertEquals(1, (float) $db->table('main_vault_balances')->where('currency_id', $lydId)->value('cost_price'));
        $this->assertSame(
            ['LYD', 'USD', 'EUR', 'GBP', 'TND', 'EGP', 'TRY'],
            $db->table('currencies')->orderBy('id')->pluck('code')->all(),
        );

        $this->assertSame(
            ['رجب ادوال', 'صراف '.$blankCashierId],
            $db->table('cashier_vaults')->orderBy('id')->pluck('name')->all(),
        );
        $this->assertSame(
            [$cashierId, $blankCashierId],
            $db->table('cashier_vaults')->orderBy('id')->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
        );
        $this->assertSame([$branchId, $branchId], $db->table('cashier_vaults')->orderBy('id')->pluck('branch_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(14, $db->table('cashier_vault_balances')->count());
        $this->assertEquals(0, (float) $db->table('cashier_vault_balances')->max('current_balance'));

        $this->assertSame(['EG', 'TN', 'TR', 'AE'], $db->table('countries')->orderBy('sort_order')->pluck('code')->all());
        $this->assertSame(
            ['تركيا', 'الإمارات (دبي)', 'مصر'],
            $db->table('external_accounts')->orderBy('sort_order')->pluck('name')->all(),
        );
        $this->assertSame(
            ['مصر', 'تونس', 'تركيا', 'الإمارات (دبي)'],
            $db->table('external_offices')->orderBy('id')->pluck('name')->all(),
        );
        $this->assertSame(0, $db->table('work_days')->count());

        $this->assertSame($branchId, (int) DB::table('users')->where('email', 'cashier@example.test')->value('branch_id'));
        $this->assertSame($branchId, (int) DB::table('users')->where('email', 'admin@example.test')->value('branch_id'));
        $this->assertNull(DB::table('users')->where('email', 'prog@example.test')->value('branch_id'));
        $this->assertNull(DB::table('users')->where('email', 'supper@example.test')->value('branch_id'));
        $this->assertSame(8, (int) DB::table('users')->where('email', 'other@example.test')->value('branch_id'));
        $this->assertSame(0, $db->table('cashier_vaults')->where('user_id', DB::table('users')->where('email', 'other@example.test')->value('id'))->count());
    }

    private function createCompanySchema(): void
    {
        $schema = Schema::connection($this->company);

        $schema->create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('branch_mode', 16)->default('single');
            $table->timestamps();
        });
        $schema->create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        $schema->create('currencies', function (Blueprint $table): void {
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
        $schema->create('main_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $schema->create('main_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('main_vault_id');
            $table->foreignId('currency_id');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });
        $schema->create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->foreignId('branch_id')->nullable();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $schema->create('cashier_vault_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cashier_vault_id');
            $table->foreignId('currency_id');
            $table->decimal('current_balance', 18, 3)->default(0);
            $table->timestamps();
        });
        $schema->create('customers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_general')->default(false);
            $table->timestamps();
        });
        $schema->create('visa_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->boolean('is_general')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $schema->create('countries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 2)->unique();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
        });
        $schema->create('external_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('country_id')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $schema->create('external_offices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('country_id')->nullable();
            $table->timestamps();
        });
        $schema->create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at');
            $table->timestamps();
        });
    }
}
