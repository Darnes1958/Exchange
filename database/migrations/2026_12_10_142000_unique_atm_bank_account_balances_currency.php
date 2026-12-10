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
            if (! Schema::connection($connection)->hasTable('atm_bank_account_balances')) {
                return;
            }

            $indexes = collect(Schema::connection($connection)->getIndexes('atm_bank_account_balances'))
                ->pluck('name')
                ->all();

            if (in_array('atm_bank_account_balances_account_currency_unique', $indexes, true)) {
                return;
            }

            Schema::connection($connection)->table('atm_bank_account_balances', function (Blueprint $table): void {
                $table->unique(
                    ['atm_bank_account_id', 'currency_id'],
                    'atm_bank_account_balances_account_currency_unique',
                );
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('atm_bank_account_balances')) {
                return;
            }

            Schema::connection($connection)->table('atm_bank_account_balances', function (Blueprint $table): void {
                $table->dropUnique('atm_bank_account_balances_account_currency_unique');
            });
        });
    }
};
