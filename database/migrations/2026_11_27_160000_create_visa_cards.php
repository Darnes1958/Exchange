<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('visa_banks')) {
                Schema::connection($connection)->create('visa_banks', function (Blueprint $table) {
                    $table->id();
                    $table->string('name');
                    $table->boolean('is_active')->default(true);
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('visa_suppliers')) {
                Schema::connection($connection)->create('visa_suppliers', function (Blueprint $table) {
                    $table->id();
                    $table->string('name');
                    $table->string('phone', 30)->nullable();
                    $table->boolean('is_general')->default(false);
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! DB::connection($connection)->table('visa_suppliers')->where('is_general', true)->exists()) {
                DB::connection($connection)->table('visa_suppliers')->insert([
                    'name' => 'بسام',
                    'phone' => null,
                    'is_general' => true,
                    'notes' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (! Schema::connection($connection)->hasTable('visa_card_holders')) {
                Schema::connection($connection)->create('visa_card_holders', function (Blueprint $table) {
                    $table->id();
                    $table->string('national_id', 40)->unique();
                    $table->string('phone', 30)->unique();
                    $table->string('name');
                    $table->string('identity', 255);
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('visa_cards')) {
                Schema::connection($connection)->create('visa_cards', function (Blueprint $table) {
                    $table->id();
                    $table->string('code', 4)->unique();
                    $table->foreignId('visa_bank_id')->constrained('visa_banks');
                    $table->string('bank_branch');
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
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('visa_card_events')) {
                Schema::connection($connection)->create('visa_card_events', function (Blueprint $table) {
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
                    $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts');
                    $table->string('sold_to')->nullable();
                    $table->decimal('profit', 18, 3)->nullable();
                    $table->text('notes')->nullable();
                    $table->foreignId('work_day_id')->constrained('work_days');
                    $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_name')->nullable();
                    $table->timestamps();
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('visa_card_events');
            Schema::connection($connection)->dropIfExists('visa_cards');
            Schema::connection($connection)->dropIfExists('visa_card_holders');
            Schema::connection($connection)->dropIfExists('visa_suppliers');
            Schema::connection($connection)->dropIfExists('visa_banks');
        });
    }
};
