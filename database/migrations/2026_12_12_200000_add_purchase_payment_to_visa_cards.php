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
            if (! Schema::connection($connection)->hasTable('visa_cards')) {
                return;
            }

            Schema::connection($connection)->table('visa_cards', function (Blueprint $table) use ($connection): void {
                if (! Schema::connection($connection)->hasColumn('visa_cards', 'paid_amount')) {
                    $table->decimal('paid_amount', 18, 3)->nullable()->after('purchase_price');
                }

                if (! Schema::connection($connection)->hasColumn('visa_cards', 'purchase_settlement')) {
                    $table->string('purchase_settlement', 16)->nullable()->after('paid_amount');
                }

                if (! Schema::connection($connection)->hasColumn('visa_cards', 'purchase_bank_account_id')) {
                    $table->unsignedBigInteger('purchase_bank_account_id')->nullable()->after('purchase_settlement');
                }
            });

            // البطاقات القديمة: المدفوع = سعر الشراء نقداً.
            DB::connection($connection)->table('visa_cards')
                ->whereNull('paid_amount')
                ->update([
                    'paid_amount' => DB::raw('purchase_price'),
                    'purchase_settlement' => 'cash',
                ]);
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('visa_cards')) {
                return;
            }

            Schema::connection($connection)->table('visa_cards', function (Blueprint $table) use ($connection): void {
                if (Schema::connection($connection)->hasColumn('visa_cards', 'purchase_bank_account_id')) {
                    $table->dropColumn('purchase_bank_account_id');
                }

                if (Schema::connection($connection)->hasColumn('visa_cards', 'purchase_settlement')) {
                    $table->dropColumn('purchase_settlement');
                }

                if (Schema::connection($connection)->hasColumn('visa_cards', 'paid_amount')) {
                    $table->dropColumn('paid_amount');
                }
            });
        });
    }
};
