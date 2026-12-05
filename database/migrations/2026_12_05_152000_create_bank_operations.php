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
            if (! Schema::connection($connection)->hasTable('bank_operation_types')) {
                Schema::connection($connection)->create('bank_operation_types', function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                    $table->string('effect', 8);
                    $table->boolean('is_active')->default(true);
                    $table->timestamps();
                    $table->unique('name');
                });
            }

            if (DB::connection($connection)->table('bank_operation_types')->count() === 0) {
                $now = now();

                DB::connection($connection)->table('bank_operation_types')->insert([
                    ['name' => 'إيداع', 'effect' => 'in', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                    ['name' => 'سحب', 'effect' => 'out', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                    ['name' => 'عمولة مصرفية', 'effect' => 'out', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                ]);
            }

            if (! Schema::connection($connection)->hasTable('bank_operations')) {
                Schema::connection($connection)->create('bank_operations', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('bank_account_id')->constrained('bank_accounts');
                    $table->foreignId('currency_id')->constrained('currencies');
                    $table->foreignId('bank_operation_type_id')->constrained('bank_operation_types');
                    $table->date('operation_date');
                    $table->decimal('amount', 18, 3);
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('user_name')->nullable();
                    $table->timestamps();
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('bank_operations');
            Schema::connection($connection)->dropIfExists('bank_operation_types');
        });
    }
};
