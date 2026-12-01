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
            if (Schema::connection($connection)->hasTable('exchange_deals')
                && ! Schema::connection($connection)->hasColumn('exchange_deals', 'paid_amount')) {
                Schema::connection($connection)->table('exchange_deals', function (Blueprint $table): void {
                    $table->decimal('paid_amount', 18, 3)->default(0);
                });

                DB::connection($connection)->table('exchange_deals')->update([
                    'paid_amount' => DB::raw('lyd_amount'),
                ]);
            }

            if (Schema::connection($connection)->hasTable('vouchers')
                && Schema::connection($connection)->hasTable('exchange_deals')
                && ! Schema::connection($connection)->hasColumn('vouchers', 'exchange_deal_id')) {
                Schema::connection($connection)->table('vouchers', function (Blueprint $table): void {
                    $table->foreignId('exchange_deal_id')->nullable()->constrained('exchange_deals')->nullOnDelete();
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (Schema::connection($connection)->hasColumn('vouchers', 'exchange_deal_id')) {
                Schema::connection($connection)->table('vouchers', function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('exchange_deal_id');
                });
            }

            if (Schema::connection($connection)->hasColumn('exchange_deals', 'paid_amount')) {
                Schema::connection($connection)->table('exchange_deals', function (Blueprint $table): void {
                    $table->dropColumn('paid_amount');
                });
            }
        });
    }
};
