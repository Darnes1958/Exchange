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
            if (! Schema::connection($connection)->hasTable('vouchers')) {
                return;
            }

            Schema::connection($connection)->table('vouchers', function (Blueprint $table) use ($connection): void {
                if (! Schema::connection($connection)->hasColumn('vouchers', 'cashier_vault_id')) {
                    $table->unsignedBigInteger('cashier_vault_id')->nullable();
                }

                if (! Schema::connection($connection)->hasColumn('vouchers', 'main_vault_id')) {
                    $table->unsignedBigInteger('main_vault_id')->nullable();
                }
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('vouchers')) {
                return;
            }

            Schema::connection($connection)->table('vouchers', function (Blueprint $table) use ($connection): void {
                if (Schema::connection($connection)->hasColumn('vouchers', 'cashier_vault_id')) {
                    $table->dropColumn('cashier_vault_id');
                }

                if (Schema::connection($connection)->hasColumn('vouchers', 'main_vault_id')) {
                    $table->dropColumn('main_vault_id');
                }
            });
        });
    }
};
