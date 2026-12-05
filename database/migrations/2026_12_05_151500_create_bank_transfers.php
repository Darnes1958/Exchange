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
            if (Schema::connection($connection)->hasTable('bank_transfers')) {
                return;
            }

            Schema::connection($connection)->create('bank_transfers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('from_bank_account_id')->constrained('bank_accounts');
                $table->foreignId('to_bank_account_id')->constrained('bank_accounts');
                $table->foreignId('currency_id')->constrained('currencies');
                $table->date('transfer_date');
                $table->decimal('amount', 18, 3);
                $table->string('method', 16);
                $table->string('check_number', 50)->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name')->nullable();
                $table->timestamps();
                $table->unique(['from_bank_account_id', 'check_number'], 'bank_transfers_check_unique');
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('bank_transfers');
        });
    }
};
