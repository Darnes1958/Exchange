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
            if (! Schema::connection($connection)->hasTable('custody_handovers')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('custody_handovers', 'source_handover_id')) {
                Schema::connection($connection)->table('custody_handovers', function (Blueprint $table): void {
                    $table->unsignedBigInteger('source_handover_id')->nullable()->index();
                });
            }

            $openDayIds = DB::connection($connection)->table('work_days')
                ->where('status', 'open')
                ->pluck('id');

            if ($openDayIds->isEmpty()) {
                return;
            }

            $returns = DB::connection($connection)->table('custody_handovers')
                ->where('type', 'return')
                ->whereNull('source_handover_id')
                ->whereIn('work_day_id', $openDayIds)
                ->orderBy('id')
                ->get();

            foreach ($returns as $return) {
                $issueId = DB::connection($connection)->table('custody_handovers')
                    ->where('type', 'issue')
                    ->where('cashier_vault_id', $return->cashier_vault_id)
                    ->where('work_day_id', $return->work_day_id)
                    ->where('id', '<', $return->id)
                    ->orderByDesc('id')
                    ->value('id');

                if ($issueId) {
                    DB::connection($connection)->table('custody_handovers')
                        ->where('id', $return->id)
                        ->update(['source_handover_id' => $issueId]);
                }
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('custody_handovers')) {
                return;
            }

            if (Schema::connection($connection)->hasColumn('custody_handovers', 'source_handover_id')) {
                Schema::connection($connection)->table('custody_handovers', function (Blueprint $table): void {
                    $table->dropIndex(['source_handover_id']);
                    $table->dropColumn('source_handover_id');
                });
            }
        });
    }
};
