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
            if (! Schema::connection($connection)->hasTable('visa_cards')
                || Schema::connection($connection)->hasColumn('visa_cards', 'returned_at')) {
                return;
            }

            Schema::connection($connection)->table('visa_cards', function (Blueprint $table): void {
                $table->date('returned_at')->nullable()->after('delivered_at');
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('visa_cards')
                || ! Schema::connection($connection)->hasColumn('visa_cards', 'returned_at')) {
                return;
            }

            Schema::connection($connection)->table('visa_cards', function (Blueprint $table): void {
                $table->dropColumn('returned_at');
            });
        });
    }
};
