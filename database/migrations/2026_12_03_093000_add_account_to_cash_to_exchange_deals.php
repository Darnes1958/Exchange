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
            if (! Schema::connection($connection)->hasTable('exchange_deals')
                || Schema::connection($connection)->hasColumn('exchange_deals', 'account_to_cash')) {
                return;
            }

            Schema::connection($connection)->table('exchange_deals', function (Blueprint $table): void {
                $table->boolean('account_to_cash')->default(false);
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasColumn('exchange_deals', 'account_to_cash')) {
                return;
            }

            Schema::connection($connection)->table('exchange_deals', function (Blueprint $table): void {
                $table->dropColumn('account_to_cash');
            });
        });
    }
};
