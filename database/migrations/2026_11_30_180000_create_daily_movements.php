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
            if (! Schema::connection($connection)->hasTable('daily_movement_counters')) {
                Schema::connection($connection)->create('daily_movement_counters', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('work_day_id')->constrained('work_days')->cascadeOnDelete();
                    $table->unsignedBigInteger('user_id');
                    $table->string('prefix', 1);
                    $table->unsignedInteger('last_sequence')->default(0);
                    $table->timestamps();
                    $table->unique(['work_day_id', 'user_id', 'prefix'], 'daily_movement_counters_unique');
                });
            }

            if (! Schema::connection($connection)->hasTable('daily_movements')) {
                Schema::connection($connection)->create('daily_movements', function (Blueprint $table): void {
                    $table->id();
                    $table->foreignId('work_day_id')->constrained('work_days')->cascadeOnDelete();
                    $table->unsignedBigInteger('branch_id')->nullable();
                    $table->string('actor_type', 16);
                    $table->unsignedBigInteger('user_id');
                    $table->string('user_name');
                    $table->unsignedBigInteger('cashier_vault_id')->nullable();
                    $table->string('prefix', 1);
                    $table->unsignedInteger('sequence');
                    $table->string('serial', 16);
                    $table->string('kind', 40);
                    $table->string('title');
                    $table->decimal('amount', 18, 3)->nullable();
                    $table->string('movable_type');
                    $table->unsignedBigInteger('movable_id');
                    $table->timestamps();
                    $table->unique(['work_day_id', 'user_id', 'prefix', 'sequence'], 'daily_movements_seq_unique');
                    $table->index(['work_day_id', 'branch_id']);
                    $table->index(['movable_type', 'movable_id']);
                    $table->index('serial');
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('daily_movements');
            Schema::connection($connection)->dropIfExists('daily_movement_counters');
        });
    }
};
