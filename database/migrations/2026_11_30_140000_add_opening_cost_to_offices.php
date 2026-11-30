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
            if (Schema::connection($connection)->hasTable('transfer_offices')
                && ! Schema::connection($connection)->hasColumn('transfer_offices', 'opening_balance')) {
                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table): void {
                    $table->decimal('opening_balance', 18, 3)->default(0);
                    $table->decimal('cost_price', 18, 6)->nullable();
                });
            }

            if (Schema::connection($connection)->hasTable('external_office_balances')
                && ! Schema::connection($connection)->hasColumn('external_office_balances', 'opening_balance')) {
                Schema::connection($connection)->table('external_office_balances', function (Blueprint $table): void {
                    $table->decimal('opening_balance', 18, 3)->default(0);
                    $table->decimal('cost_price', 18, 6)->nullable();
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (Schema::connection($connection)->hasColumn('transfer_offices', 'opening_balance')) {
                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table): void {
                    $table->dropColumn(['opening_balance', 'cost_price']);
                });
            }

            if (Schema::connection($connection)->hasColumn('external_office_balances', 'opening_balance')) {
                Schema::connection($connection)->table('external_office_balances', function (Blueprint $table): void {
                    $table->dropColumn(['opening_balance', 'cost_price']);
                });
            }
        });
    }
};
