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
            if (! Schema::connection($connection)->hasTable('vouchers')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('vouchers', 'rate')) {
                Schema::connection($connection)->table('vouchers', function (Blueprint $table): void {
                    $table->decimal('rate', 18, 6)->default(1);
                });
            }

            if (! Schema::connection($connection)->hasColumn('vouchers', 'lyd_amount')) {
                Schema::connection($connection)->table('vouchers', function (Blueprint $table): void {
                    $table->decimal('lyd_amount', 18, 3)->default(0);
                });

                DB::connection($connection)->table('vouchers')->update([
                    'lyd_amount' => DB::raw('amount'),
                ]);
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('vouchers')) {
                return;
            }

            Schema::connection($connection)->table('vouchers', function (Blueprint $table) use ($connection): void {
                if (Schema::connection($connection)->hasColumn('vouchers', 'lyd_amount')) {
                    $table->dropColumn('lyd_amount');
                }

                if (Schema::connection($connection)->hasColumn('vouchers', 'rate')) {
                    $table->dropColumn('rate');
                }
            });
        });
    }
};
