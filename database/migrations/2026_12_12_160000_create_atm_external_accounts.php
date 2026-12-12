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
            if (! Schema::connection($connection)->hasTable('atm_external_accounts')) {
                Schema::connection($connection)->create('atm_external_accounts', function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                    $table->boolean('is_active')->default(true);
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('atm_external_account_balances')) {
                Schema::connection($connection)->create('atm_external_account_balances', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('atm_external_account_id')->constrained('atm_external_accounts')->cascadeOnDelete();
                    $table->foreignId('currency_id')->constrained('currencies');
                    $table->decimal('opening_balance', 18, 3)->default(0);
                    $table->decimal('current_balance', 18, 3)->default(0);
                    $table->timestamps();
                    $table->unique(['atm_external_account_id', 'currency_id'], 'atm_ext_acc_bal_account_currency_unique');
                });
            }

            if (! Schema::connection($connection)->hasTable('atm_external_fundings')) {
                Schema::connection($connection)->create('atm_external_fundings', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('work_day_id')->constrained('work_days');
                    $table->foreignId('atm_machine_id')->constrained('atm_machines');
                    $table->foreignId('atm_bank_account_id')->constrained('atm_bank_accounts');
                    $table->foreignId('atm_external_account_id')->constrained('atm_external_accounts');
                    $table->foreignId('currency_id')->constrained('currencies');
                    $table->decimal('amount', 18, 3);
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_name')->nullable();
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (Schema::connection($connection)->hasTable('atm_machines')
                && ! Schema::connection($connection)->hasColumn('atm_machines', 'atm_external_account_id')) {
                Schema::connection($connection)->table('atm_machines', function (Blueprint $table): void {
                    // بدون unique هنا: SQL Server يرفض تكرار NULL في فهرس فريد عادي.
                    $table->unsignedBigInteger('atm_external_account_id')->nullable()->after('atm_bank_account_id');
                });
            }

            if (Schema::connection($connection)->hasTable('atm_machines')
                && Schema::connection($connection)->hasColumn('atm_machines', 'atm_external_account_id')) {
                $indexExists = collect(DB::connection($connection)->select(
                    "SELECT 1 AS ok FROM sys.indexes WHERE name = N'atm_machines_atm_external_account_id_unique' AND object_id = OBJECT_ID(N'atm_machines')"
                ))->isNotEmpty();

                if (! $indexExists) {
                    // فهرس فريد مُصفّى يسمح بعدة ماكينات بلا حساب، ويمنع ربط نفس الحساب بأكثر من ماكينة.
                    DB::connection($connection)->statement(
                        'CREATE UNIQUE INDEX atm_machines_atm_external_account_id_unique ON atm_machines (atm_external_account_id) WHERE atm_external_account_id IS NOT NULL'
                    );
                }
            }

            if (Schema::connection($connection)->hasTable('atm_office_settlements')) {
                if (! Schema::connection($connection)->hasColumn('atm_office_settlements', 'atm_external_account_id')) {
                    Schema::connection($connection)->table('atm_office_settlements', function (Blueprint $table): void {
                        $table->unsignedBigInteger('atm_external_account_id')->nullable()->after('external_office_id');
                    });
                }

                if (Schema::connection($connection)->hasColumn('atm_office_settlements', 'external_account_id')) {
                    Schema::connection($connection)->table('atm_office_settlements', function (Blueprint $table): void {
                        $table->dropConstrainedForeignId('external_account_id');
                    });
                }
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (Schema::connection($connection)->hasTable('atm_office_settlements')
                && Schema::connection($connection)->hasColumn('atm_office_settlements', 'atm_external_account_id')) {
                Schema::connection($connection)->table('atm_office_settlements', function (Blueprint $table): void {
                    $table->dropColumn('atm_external_account_id');
                });
            }

            if (Schema::connection($connection)->hasTable('atm_machines')
                && Schema::connection($connection)->hasColumn('atm_machines', 'atm_external_account_id')) {
                DB::connection($connection)->statement(
                    'DROP INDEX IF EXISTS atm_machines_atm_external_account_id_unique ON atm_machines'
                );

                Schema::connection($connection)->table('atm_machines', function (Blueprint $table): void {
                    $table->dropColumn('atm_external_account_id');
                });
            }

            Schema::connection($connection)->dropIfExists('atm_external_fundings');
            Schema::connection($connection)->dropIfExists('atm_external_account_balances');
            Schema::connection($connection)->dropIfExists('atm_external_accounts');
        });
    }
};
