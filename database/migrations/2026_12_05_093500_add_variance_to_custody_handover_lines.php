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
            if (! Schema::connection($connection)->hasTable('custody_handover_lines')) {
                return;
            }

            Schema::connection($connection)->table('custody_handover_lines', function (Blueprint $table) use ($connection): void {
                if (! Schema::connection($connection)->hasColumn('custody_handover_lines', 'expected_amount')) {
                    $table->decimal('expected_amount', 18, 3)->nullable();
                }

                if (! Schema::connection($connection)->hasColumn('custody_handover_lines', 'variance_amount')) {
                    $table->decimal('variance_amount', 18, 3)->nullable();
                }
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('custody_handover_lines')) {
                return;
            }

            Schema::connection($connection)->table('custody_handover_lines', function (Blueprint $table) use ($connection): void {
                if (Schema::connection($connection)->hasColumn('custody_handover_lines', 'variance_amount')) {
                    $table->dropColumn('variance_amount');
                }

                if (Schema::connection($connection)->hasColumn('custody_handover_lines', 'expected_amount')) {
                    $table->dropColumn('expected_amount');
                }
            });
        });
    }
};
