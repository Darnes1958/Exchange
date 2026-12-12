<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use App\Enums\AtmAssigneeType;
use App\Enums\AtmWithdrawalStatus;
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
            if (! Schema::connection($connection)->hasTable('atm_machines')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('atm_machines', 'current_balance')) {
                Schema::connection($connection)->table('atm_machines', function (Blueprint $table): void {
                    $table->decimal('current_balance', 18, 3)->default(0)->after('bank_fee_rate');
                });
            }

            $this->backfill($connection);
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('atm_machines')) {
                return;
            }

            if (Schema::connection($connection)->hasColumn('atm_machines', 'current_balance')) {
                Schema::connection($connection)->table('atm_machines', function (Blueprint $table): void {
                    $table->dropColumn('current_balance');
                });
            }
        });
    }

    private function backfill(string $connection): void
    {
        if (! Schema::connection($connection)->hasTable('atm_withdrawals')) {
            return;
        }

        $branch = AtmAssigneeType::Branch->value;
        $machines = DB::connection($connection)->table('atm_machines')->orderBy('id')->get(['id']);

        foreach ($machines as $machine) {
            $withdrawals = DB::connection($connection)->table('atm_withdrawals')
                ->where('atm_machine_id', $machine->id)
                ->where('assignee_type', $branch)
                ->orderBy('id')
                ->get(['id', 'net_payable_usd', 'payable_remaining_usd', 'status']);

            $netTotal = 0.0;
            $paidTotal = 0.0;

            foreach ($withdrawals as $withdrawal) {
                $net = round((float) $withdrawal->net_payable_usd, 3);
                $paid = round((float) DB::connection($connection)->table('atm_cash_deliveries')
                    ->where('atm_withdrawal_id', $withdrawal->id)
                    ->sum('amount_usd'), 3);
                $remaining = round($net - $paid, 3);
                $netTotal = round($netTotal + $net, 3);
                $paidTotal = round($paidTotal + $paid, 3);

                $status = AtmWithdrawalStatus::Partial->value;

                if (abs($remaining) <= 0.0005) {
                    $remaining = 0.0;
                    $status = AtmWithdrawalStatus::Settled->value;
                } elseif (abs($remaining - $net) <= 0.0005) {
                    $status = AtmWithdrawalStatus::Open->value;
                }

                DB::connection($connection)->table('atm_withdrawals')
                    ->where('id', $withdrawal->id)
                    ->update([
                        'payable_remaining_usd' => number_format($remaining, 3, '.', ''),
                        'status' => $status,
                    ]);
            }

            DB::connection($connection)->table('atm_machines')
                ->where('id', $machine->id)
                ->update([
                    'current_balance' => number_format(round($netTotal - $paidTotal, 3), 3, '.', ''),
                ]);
        }
    }
};
