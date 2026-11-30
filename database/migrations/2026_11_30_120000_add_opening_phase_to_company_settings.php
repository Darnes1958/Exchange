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
            if (! Schema::connection($connection)->hasTable('company_settings')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('company_settings', 'opening_phase')) {
                Schema::connection($connection)->table('company_settings', function (Blueprint $table): void {
                    $table->boolean('opening_phase')->default(true);
                });
            }

            $started = false;

            foreach ([
                'work_days',
                'exchange_deals',
                'internal_transfers',
                'external_transfers',
                'external_bank_movements',
                'visa_cards',
                'custody_handovers',
                'vouchers',
            ] as $table) {
                if (Schema::connection($connection)->hasTable($table)
                    && DB::connection($connection)->table($table)->exists()) {
                    $started = true;

                    break;
                }
            }

            if ($started) {
                DB::connection($connection)->table('company_settings')->update([
                    'opening_phase' => false,
                ]);
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasColumn('company_settings', 'opening_phase')) {
                return;
            }

            Schema::connection($connection)->table('company_settings', function (Blueprint $table): void {
                $table->dropColumn('opening_phase');
            });
        });
    }
};
