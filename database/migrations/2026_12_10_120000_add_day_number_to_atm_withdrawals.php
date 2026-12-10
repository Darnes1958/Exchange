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
            if (! Schema::connection($connection)->hasTable('atm_withdrawals')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('atm_withdrawals', 'day_number')) {
                Schema::connection($connection)->table('atm_withdrawals', function (Blueprint $table): void {
                    $table->unsignedInteger('day_number')->default(0)->after('work_day_id');
                });
            }

            $rows = DB::connection($connection)
                ->table('atm_withdrawals')
                ->orderBy('work_day_id')
                ->orderBy('id')
                ->get(['id', 'work_day_id']);

            $counters = [];

            foreach ($rows as $row) {
                $workDayId = (int) $row->work_day_id;
                $counters[$workDayId] = ($counters[$workDayId] ?? 0) + 1;

                DB::connection($connection)->table('atm_withdrawals')
                    ->where('id', $row->id)
                    ->update(['day_number' => $counters[$workDayId]]);
            }

            Schema::connection($connection)->table('atm_withdrawals', function (Blueprint $table) use ($connection): void {
                $sm = Schema::connection($connection);
                $indexes = collect($sm->getIndexes('atm_withdrawals'))
                    ->pluck('name')
                    ->all();

                if (! in_array('atm_withdrawals_work_day_id_day_number_unique', $indexes, true)) {
                    $table->unique(['work_day_id', 'day_number']);
                }
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('atm_withdrawals')) {
                return;
            }

            Schema::connection($connection)->table('atm_withdrawals', function (Blueprint $table) use ($connection): void {
                $indexes = collect(Schema::connection($connection)->getIndexes('atm_withdrawals'))
                    ->pluck('name')
                    ->all();

                if (in_array('atm_withdrawals_work_day_id_day_number_unique', $indexes, true)) {
                    $table->dropUnique(['work_day_id', 'day_number']);
                }

                if (Schema::connection($connection)->hasColumn('atm_withdrawals', 'day_number')) {
                    $table->dropColumn('day_number');
                }
            });
        });
    }
};
