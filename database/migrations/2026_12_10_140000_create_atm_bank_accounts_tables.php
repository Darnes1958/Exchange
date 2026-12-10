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
            if (! Schema::connection($connection)->hasTable('atm_bank_accounts')) {
                Schema::connection($connection)->create('atm_bank_accounts', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('local_bank_branch_id')->constrained('local_bank_branches');
                    $table->string('account_number');
                    $table->boolean('is_active')->default(true);
                    $table->text('notes')->nullable();
                    $table->timestamps();
                    $table->unique('account_number');
                });
            }

            if (! Schema::connection($connection)->hasTable('atm_bank_account_balances')) {
                Schema::connection($connection)->create('atm_bank_account_balances', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('atm_bank_account_id')->constrained('atm_bank_accounts')->cascadeOnDelete();
                    $table->foreignId('currency_id')->constrained('currencies');
                    $table->decimal('opening_balance', 18, 3)->default(0);
                    $table->decimal('current_balance', 18, 3)->default(0);
                    $table->decimal('cost_price', 18, 6)->nullable();
                    $table->timestamps();
                    $table->unique(['atm_bank_account_id', 'currency_id']);
                });
            }

            if (Schema::connection($connection)->hasTable('atm_machines')
                && Schema::connection($connection)->hasColumn('atm_machines', 'bank_account_id')
                && ! Schema::connection($connection)->hasColumn('atm_machines', 'atm_bank_account_id')) {
                Schema::connection($connection)->table('atm_machines', function (Blueprint $table): void {
                    $table->unsignedBigInteger('atm_bank_account_id')->nullable()->after('name');
                });
                Schema::connection($connection)->table('atm_machines', function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('bank_account_id');
                });
            }

            if (Schema::connection($connection)->hasTable('atm_withdrawals')
                && Schema::connection($connection)->hasColumn('atm_withdrawals', 'bank_account_id')
                && ! Schema::connection($connection)->hasColumn('atm_withdrawals', 'atm_bank_account_id')) {
                Schema::connection($connection)->table('atm_withdrawals', function (Blueprint $table): void {
                    $table->unsignedBigInteger('atm_bank_account_id')->nullable()->after('atm_machine_id');
                });
                Schema::connection($connection)->table('atm_withdrawals', function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('bank_account_id');
                });
            }

            if (Schema::connection($connection)->hasTable('atm_bank_fees')
                && Schema::connection($connection)->hasColumn('atm_bank_fees', 'bank_account_id')
                && ! Schema::connection($connection)->hasColumn('atm_bank_fees', 'atm_bank_account_id')) {
                Schema::connection($connection)->table('atm_bank_fees', function (Blueprint $table): void {
                    $table->unsignedBigInteger('atm_bank_account_id')->nullable()->after('work_day_id');
                });
                Schema::connection($connection)->table('atm_bank_fees', function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('bank_account_id');
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('atm_bank_account_balances');
            Schema::connection($connection)->dropIfExists('atm_bank_accounts');
        });
    }
};
