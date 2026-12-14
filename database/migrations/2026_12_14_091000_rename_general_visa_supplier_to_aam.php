<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('visa_suppliers')) {
                return;
            }

            DB::connection($connection)
                ->table('visa_suppliers')
                ->where('is_general', true)
                ->where('name', 'بسام')
                ->update([
                    'name' => 'عام',
                    'updated_at' => now(),
                ]);
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('visa_suppliers')) {
                return;
            }

            DB::connection($connection)
                ->table('visa_suppliers')
                ->where('is_general', true)
                ->where('name', 'عام')
                ->update([
                    'name' => 'بسام',
                    'updated_at' => now(),
                ]);
        });
    }
};
