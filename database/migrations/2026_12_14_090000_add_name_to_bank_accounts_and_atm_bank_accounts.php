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
            $this->addNameColumn($connection, 'bank_accounts');
            $this->addNameColumn($connection, 'atm_bank_accounts');
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            $this->dropNameColumn($connection, 'bank_accounts');
            $this->dropNameColumn($connection, 'atm_bank_accounts');
        });
    }

    private function addNameColumn(string $connection, string $table): void
    {
        if (! Schema::connection($connection)->hasTable($table)
            || Schema::connection($connection)->hasColumn($table, 'name')) {
            return;
        }

        Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
            $blueprint->string('name')->nullable()->after('local_bank_branch_id');
        });

        DB::connection($connection)
            ->table($table)
            ->where(function ($query): void {
                $query->whereNull('name')->orWhere('name', '');
            })
            ->update([
                'name' => DB::raw('account_number'),
            ]);
    }

    private function dropNameColumn(string $connection, string $table): void
    {
        if (! Schema::connection($connection)->hasTable($table)
            || ! Schema::connection($connection)->hasColumn($table, 'name')) {
            return;
        }

        Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
            $blueprint->dropColumn('name');
        });
    }
};
