<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use App\Support\DefaultCountries;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('countries')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('countries', 'sort_order')) {
                Schema::connection($connection)->table('countries', function (Blueprint $table) {
                    $table->unsignedSmallInteger('sort_order')->default(100);
                });
            }

            DefaultCountries::insertMissing($connection);
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('countries')) {
                return;
            }

            if (Schema::connection($connection)->hasColumn('countries', 'sort_order')) {
                Schema::connection($connection)->table('countries', function (Blueprint $table) {
                    $table->dropColumn('sort_order');
                });
            }
        });
    }
};
