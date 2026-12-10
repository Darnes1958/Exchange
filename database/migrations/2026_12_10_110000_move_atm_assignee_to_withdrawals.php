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
                return;
            }

            $columns = array_values(array_filter(
                ['assignee_type', 'branch_id', 'external_office_id'],
                fn (string $column): bool => Schema::connection($connection)->hasColumn('atm_machines', $column),
            ));

            if ($columns === []) {
                return;
            }

            Schema::connection($connection)->table('atm_machines', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('atm_machines')) {
                return;
            }

            Schema::connection($connection)->table('atm_machines', function (Blueprint $table) use ($connection): void {
                if (! Schema::connection($connection)->hasColumn('atm_machines', 'assignee_type')) {
                    $table->string('assignee_type', 32)->nullable();
                }

                if (! Schema::connection($connection)->hasColumn('atm_machines', 'branch_id')) {
                    $table->unsignedBigInteger('branch_id')->nullable();
                }

                if (! Schema::connection($connection)->hasColumn('atm_machines', 'external_office_id')) {
                    $table->unsignedBigInteger('external_office_id')->nullable();
                }
            });
        });
    }
};
