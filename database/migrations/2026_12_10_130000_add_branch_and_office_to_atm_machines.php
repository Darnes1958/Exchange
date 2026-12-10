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
            if (! Schema::connection($connection)->hasTable('atm_machines')) {
                return;
            }

            Schema::connection($connection)->table('atm_machines', function (Blueprint $table) use ($connection): void {
                if (! Schema::connection($connection)->hasColumn('atm_machines', 'branch_id')) {
                    $table->unsignedBigInteger('branch_id')->nullable()->after('bank_account_id');
                }

                if (! Schema::connection($connection)->hasColumn('atm_machines', 'external_office_id')) {
                    $table->unsignedBigInteger('external_office_id')->nullable()->after('branch_id');
                }
            });

            $fallbackBranchId = DB::connection($connection)->table('branches')->orderBy('id')->value('id');

            if ($fallbackBranchId) {
                DB::connection($connection)->table('atm_machines')
                    ->whereNull('branch_id')
                    ->update(['branch_id' => $fallbackBranchId]);
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('atm_machines')) {
                return;
            }

            Schema::connection($connection)->table('atm_machines', function (Blueprint $table) use ($connection): void {
                if (Schema::connection($connection)->hasColumn('atm_machines', 'external_office_id')) {
                    $table->dropColumn('external_office_id');
                }

                if (Schema::connection($connection)->hasColumn('atm_machines', 'branch_id')) {
                    $table->dropColumn('branch_id');
                }
            });
        });
    }
};
