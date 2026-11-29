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
                Schema::connection($connection)->create('countries', function (Blueprint $table) {
                    $table->id();
                    $table->string('name');
                    $table->string('code', 2)->unique();
                    $table->timestamps();
                });
            }

            DefaultCountries::insertMissing($connection);

            if (Schema::connection($connection)->hasTable('external_offices')
                && ! Schema::connection($connection)->hasColumn('external_offices', 'country_id')) {
                Schema::connection($connection)->table('external_offices', function (Blueprint $table) {
                    $table->foreignId('country_id')->nullable()->constrained('countries');
                });
            }

            if (Schema::connection($connection)->hasTable('transfer_offices')
                && ! Schema::connection($connection)->hasColumn('transfer_offices', 'city')) {
                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table) {
                    $table->string('city')->nullable();
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (Schema::connection($connection)->hasColumn('transfer_offices', 'city')) {
                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table) {
                    $table->dropColumn('city');
                });
            }

            if (Schema::connection($connection)->hasColumn('external_offices', 'country_id')) {
                Schema::connection($connection)->table('external_offices', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('country_id');
                });
            }

            Schema::connection($connection)->dropIfExists('countries');
        });
    }
};
