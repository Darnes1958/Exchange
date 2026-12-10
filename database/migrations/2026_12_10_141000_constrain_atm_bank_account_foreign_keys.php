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
            $this->constrain($connection, 'atm_machines', 'atm_bank_account_id');
            $this->constrain($connection, 'atm_withdrawals', 'atm_bank_account_id');
            $this->constrain($connection, 'atm_bank_fees', 'atm_bank_account_id');
        });
    }

    public function down(): void
    {
        // Keep foreign keys; rolling back would reintroduce nullable orphan columns.
    }

    private function constrain(string $connection, string $table, string $column): void
    {
        if (! Schema::connection($connection)->hasTable($table)
            || ! Schema::connection($connection)->hasColumn($table, $column)
            || ! Schema::connection($connection)->hasTable('atm_bank_accounts')) {
            return;
        }

        $foreign = $table.'_'.$column.'_foreign';
        $indexes = collect(Schema::connection($connection)->getForeignKeys($table))
            ->pluck('name')
            ->all();

        if (in_array($foreign, $indexes, true)) {
            return;
        }

        Schema::connection($connection)->table($table, function (Blueprint $blueprint) use ($column): void {
            $blueprint->foreign($column)->references('id')->on('atm_bank_accounts');
        });
    }
};
