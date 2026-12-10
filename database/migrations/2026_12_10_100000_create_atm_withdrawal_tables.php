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
            if (! Schema::connection($connection)->hasTable('atm_machines')) {
                Schema::connection($connection)->create('atm_machines', function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                    $table->unsignedBigInteger('atm_bank_account_id');
                    $table->unsignedBigInteger('branch_id');
                    $table->unsignedBigInteger('external_office_id')->nullable();
                    $table->decimal('bank_fee_rate', 9, 3)->default(0);
                    $table->boolean('is_active')->default(true);
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('atm_withdrawals')) {
                Schema::connection($connection)->create('atm_withdrawals', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('work_day_id')->constrained('work_days');
                    $table->unsignedInteger('day_number');
                    $table->foreignId('atm_machine_id')->constrained('atm_machines');
                    $table->unsignedBigInteger('atm_bank_account_id');
                    $table->date('withdrawal_date');
                    $table->unique(['work_day_id', 'day_number']);
                    $table->decimal('lyd_amount', 18, 3);
                    $table->decimal('rate', 18, 6);
                    $table->decimal('usd_amount', 18, 3);
                    $table->decimal('our_fee_rate', 9, 3);
                    $table->decimal('bank_fee_rate', 9, 3);
                    $table->decimal('our_fee_usd', 18, 3);
                    $table->decimal('bank_fee_usd', 18, 3);
                    $table->decimal('net_payable_usd', 18, 3);
                    $table->decimal('profit_usd', 18, 3);
                    $table->decimal('payable_remaining_usd', 18, 3);
                    $table->string('assignee_type', 32);
                    $table->unsignedBigInteger('branch_id')->nullable();
                    $table->unsignedBigInteger('external_office_id')->nullable();
                    $table->string('status', 16)->default('open');
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_name')->nullable();
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('atm_cash_deliveries')) {
                Schema::connection($connection)->create('atm_cash_deliveries', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('atm_withdrawal_id')->constrained('atm_withdrawals')->cascadeOnDelete();
                    $table->foreignId('work_day_id')->constrained('work_days');
                    $table->foreignId('cashier_vault_id')->constrained('cashier_vaults');
                    $table->decimal('amount_usd', 18, 3);
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_name')->nullable();
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('atm_office_settlements')) {
                Schema::connection($connection)->create('atm_office_settlements', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('atm_withdrawal_id')->constrained('atm_withdrawals')->cascadeOnDelete();
                    $table->foreignId('work_day_id')->constrained('work_days');
                    $table->foreignId('external_office_id')->constrained('external_offices');
                    $table->foreignId('external_account_id')->constrained('external_accounts');
                    $table->decimal('amount_usd', 18, 3);
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_name')->nullable();
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('atm_bank_fees')) {
                Schema::connection($connection)->create('atm_bank_fees', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('atm_withdrawal_id')->constrained('atm_withdrawals')->cascadeOnDelete();
                    $table->foreignId('work_day_id')->constrained('work_days');
                    $table->unsignedBigInteger('atm_bank_account_id');
                    $table->date('fee_date');
                    $table->decimal('amount_usd', 18, 3);
                    $table->string('narrative');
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
            Schema::connection($connection)->dropIfExists('atm_bank_fees');
            Schema::connection($connection)->dropIfExists('atm_office_settlements');
            Schema::connection($connection)->dropIfExists('atm_cash_deliveries');
            Schema::connection($connection)->dropIfExists('atm_withdrawals');
            Schema::connection($connection)->dropIfExists('atm_machines');
        });
    }
};
