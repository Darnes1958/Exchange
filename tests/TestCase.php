<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function createDailyMovementTables(): void
    {
        if (! Schema::hasTable('daily_movement_counters')) {
            Schema::create('daily_movement_counters', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('work_day_id');
                $table->unsignedBigInteger('user_id');
                $table->string('prefix', 1);
                $table->unsignedInteger('last_sequence')->default(0);
                $table->timestamps();
                $table->unique(['work_day_id', 'user_id', 'prefix']);
            });
        }

        if (! Schema::hasTable('daily_movements')) {
            Schema::create('daily_movements', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('work_day_id');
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
                $table->unique(['work_day_id', 'user_id', 'prefix', 'sequence']);
            });
        }
    }
}
