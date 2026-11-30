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
            if (! Schema::connection($connection)->hasTable('external_account_balances')
                || Schema::connection($connection)->hasColumn('external_account_balances', 'cost_price')) {
                return;
            }

            Schema::connection($connection)->table('external_account_balances', function (Blueprint $table): void {
                $table->decimal('cost_price', 18, 6)->nullable();
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasColumn('external_account_balances', 'cost_price')) {
                return;
            }

            Schema::connection($connection)->table('external_account_balances', function (Blueprint $table): void {
                $table->dropColumn('cost_price');
            });
        });
    }
};
