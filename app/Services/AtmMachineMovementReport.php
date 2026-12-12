<?php

namespace App\Services;

use App\Enums\AtmAssigneeType;
use App\Models\AtmCashDelivery;
use App\Models\AtmMachine;
use App\Models\AtmOfficeSettlement;
use App\Models\AtmWithdrawal;
use App\Models\Currency;
use App\Models\User;
use App\Support\Numbers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class AtmMachineMovementReport
{
    /**
     * @return array{
     *     machine: string,
     *     branch: string|null,
     *     currency: string,
     *     flag: string,
     *     from: string|null,
     *     to: string|null,
     *     opening: float,
     *     inbound_total: float,
     *     outbound_total: float,
     *     closing: float,
     *     stored: float,
     *     rows: list<array{date: string, kind: string, title: string, inbound: float, outbound: float, balance: float}>
     * }|null
     */
    public static function make(?int $machineId, mixed $from = null, mixed $to = null, ?User $user = null): ?array
    {
        if (! $machineId) {
            return null;
        }

        $machine = AtmMachine::findAccessible($user, $machineId);

        if (! $machine instanceof AtmMachine) {
            return null;
        }

        $machine->loadMissing('branch');

        $fromDate = self::day($from);
        $toDate = self::day($to);
        $lines = self::lines($machine);

        usort($lines, fn (array $left, array $right): int => [$left['at']->timestamp, $left['sort']] <=> [$right['at']->timestamp, $right['sort']]);

        $opening = 0.0;

        foreach ($lines as $line) {
            if ($fromDate instanceof Carbon && $line['at']->toDateString() < $fromDate->toDateString()) {
                $opening = round($opening + $line['delta'], 3);
            }
        }

        $rows = [];
        $running = $opening;
        $inboundTotal = 0.0;
        $outboundTotal = 0.0;

        foreach ($lines as $line) {
            if ($fromDate instanceof Carbon && $line['at']->toDateString() < $fromDate->toDateString()) {
                continue;
            }

            if ($toDate instanceof Carbon && $line['at']->toDateString() > $toDate->toDateString()) {
                continue;
            }

            $inbound = $line['delta'] > 0 ? round($line['delta'], 3) : 0.0;
            $outbound = $line['delta'] < 0 ? round(abs($line['delta']), 3) : 0.0;
            $running = round($running + $line['delta'], 3);
            $inboundTotal = round($inboundTotal + $inbound, 3);
            $outboundTotal = round($outboundTotal + $outbound, 3);

            $rows[] = [
                'date' => $line['at']->toDateString(),
                'kind' => $line['kind'],
                'title' => $line['title'],
                'inbound' => $inbound,
                'outbound' => $outbound,
                'balance' => $running,
            ];
        }

        return [
            'machine' => (string) $machine->name,
            'branch' => $machine->branch?->name,
            'currency' => 'USD',
            'flag' => Currency::flagMarkup('USD'),
            'from' => $fromDate?->toDateString(),
            'to' => $toDate?->toDateString(),
            'opening' => round($opening, 3),
            'inbound_total' => $inboundTotal,
            'outbound_total' => $outboundTotal,
            'closing' => round($running, 3),
            'stored' => round((float) ($machine->current_balance ?? 0), 3),
            'rows' => $rows,
        ];
    }

    /**
     * @return list<array{at: Carbon, sort: int, kind: string, title: string, delta: float}>
     */
    private static function lines(AtmMachine $machine): array
    {
        $lines = [];
        $schema = Schema::connection($machine->getConnectionName());

        if ($schema->hasTable('atm_withdrawals')) {
            $withdrawals = AtmWithdrawal::query()
                ->where('atm_machine_id', $machine->id)
                ->where('assignee_type', AtmAssigneeType::Branch->value)
                ->orderBy('id')
                ->get();

            foreach ($withdrawals as $withdrawal) {
                $usd = (float) $withdrawal->usd_amount;
                $fee = (float) $withdrawal->our_fee_usd;
                $date = $withdrawal->withdrawal_date ?? $withdrawal->created_at;
                $baseSort = (int) $withdrawal->id * 1000;

                if (abs($usd) > 0.0005) {
                    self::push(
                        $lines,
                        $date,
                        $baseSort,
                        'سحب',
                        $withdrawal->label().' بما يعادل '.Numbers::format($withdrawal->lyd_amount, 3).' د.ل',
                        $usd,
                    );
                }

                if (abs($fee) > 0.0005) {
                    self::push(
                        $lines,
                        $date,
                        $baseSort + 1,
                        'عمولة',
                        'مصروفات عمولة سحب '.Numbers::format($withdrawal->our_fee_rate, 3).'% بسعر صرف '.Numbers::format($withdrawal->rate, 4).' د.ل',
                        -$fee,
                    );
                }
            }
        }

        if ($schema->hasTable('atm_cash_deliveries') && $schema->hasTable('atm_withdrawals')) {
            $deliveries = AtmCashDelivery::query()
                ->whereHas('withdrawal', fn ($query) => $query->where('atm_machine_id', $machine->id))
                ->with(['withdrawal', 'workDay'])
                ->orderBy('id')
                ->get();

            foreach ($deliveries as $delivery) {
                $amount = (float) $delivery->amount_usd;

                if (abs($amount) <= 0.0005) {
                    continue;
                }

                $withdrawalId = (int) ($delivery->atm_withdrawal_id ?? 0);
                $label = $delivery->withdrawal?->label() ?? 'سحب';
                self::push(
                    $lines,
                    $delivery->workDay?->work_date ?? $delivery->created_at,
                    $withdrawalId * 1000 + 100 + (int) $delivery->id,
                    'دفع كاش',
                    'دفع كاش دولار — '.$label.' '.Numbers::format($amount, 3).' $',
                    -$amount,
                );
            }
        }

        if ($schema->hasTable('atm_office_settlements') && $schema->hasTable('atm_withdrawals')) {
            $settlements = AtmOfficeSettlement::query()
                ->whereHas('withdrawal', fn ($query) => $query->where('atm_machine_id', $machine->id))
                ->with(['withdrawal', 'externalOffice', 'workDay'])
                ->orderBy('id')
                ->get();

            foreach ($settlements as $settlement) {
                $amount = (float) $settlement->amount_usd;

                if (abs($amount) <= 0.0005) {
                    continue;
                }

                $withdrawalId = (int) ($settlement->atm_withdrawal_id ?? 0);
                $office = $settlement->externalOffice?->name ?? 'مكتب خارجي';
                $label = $settlement->withdrawal?->label() ?? 'سحب';
                self::push(
                    $lines,
                    $settlement->workDay?->work_date ?? $settlement->created_at,
                    $withdrawalId * 1000 + 500 + (int) $settlement->id,
                    'تحويل مكتب',
                    'تحويل لمكتب خارجي — '.$office.' / '.$label.' '.Numbers::format($amount, 3).' $',
                    -$amount,
                );
            }
        }

        return $lines;
    }

    /**
     * @param  list<array{at: Carbon, sort: int, kind: string, title: string, delta: float}>  $lines
     */
    private static function push(array &$lines, mixed $date, int $sort, string $kind, string $title, float $delta): void
    {
        if (blank($date)) {
            return;
        }

        $lines[] = [
            'at' => Carbon::parse($date)->startOfDay(),
            'sort' => $sort,
            'kind' => $kind,
            'title' => $title,
            'delta' => round($delta, 3),
        ];
    }

    private static function day(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        return Carbon::parse($value)->startOfDay();
    }
}
