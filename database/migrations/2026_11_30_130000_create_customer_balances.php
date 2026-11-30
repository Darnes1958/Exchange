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
            if (! Schema::connection($connection)->hasTable('customers')
                || Schema::connection($connection)->hasTable('customer_balances')) {
                return;
            }

            Schema::connection($connection)->create('customer_balances', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('currency_id')->constrained('currencies');
                $table->decimal('opening_balance', 18, 3)->default(0);
                $table->decimal('current_balance', 18, 3)->default(0);
                $table->timestamps();
                $table->unique(['customer_id', 'currency_id']);
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('customer_balances');
        });
    }
};
