<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('visa_supplier_balances')) {
                Schema::connection($connection)->create('visa_supplier_balances', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('visa_supplier_id')->constrained('visa_suppliers')->cascadeOnDelete();
                    $table->foreignId('currency_id')->constrained('currencies');
                    $table->decimal('opening_balance', 18, 3)->default(0);
                    $table->decimal('current_balance', 18, 3)->default(0);
                    $table->timestamps();
                    $table->unique(['visa_supplier_id', 'currency_id'], 'visa_supplier_balances_supplier_currency_unique');
                });
            }

            if (! Schema::connection($connection)->hasTable('visa_supplier_vouchers')) {
                Schema::connection($connection)->create('visa_supplier_vouchers', function (Blueprint $table): void {
                    $table->id();
                    $table->string('type', 16);
                    $table->foreignId('visa_supplier_id')->constrained('visa_suppliers');
                    $table->decimal('amount', 18, 3);
                    $table->date('voucher_date');
                    $table->string('settlement', 16)->default('cash');
                    $table->unsignedBigInteger('bank_account_id')->nullable();
                    $table->foreignId('visa_card_id')->nullable()->constrained('visa_cards')->nullOnDelete();
                    $table->foreignId('work_day_id')->constrained('work_days');
                    $table->foreignId('cashier_vault_id')->nullable()->constrained('cashier_vaults');
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_name')->nullable();
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('visa_supplier_vouchers');
            Schema::connection($connection)->dropIfExists('visa_supplier_balances');
        });
    }
};
