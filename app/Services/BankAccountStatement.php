<?php

namespace App\Services;

use App\Enums\BankOperationEffect;
use App\Enums\DailyMovementKind;
use App\Enums\DealStatus;
use App\Enums\ExternalBankDirection;
use App\Enums\ExternalBankPurpose;
use App\Enums\InternalTransferDirection;
use App\Enums\InternalTransferSettlement;
use App\Enums\InternalTransferStatus;
use App\Enums\TradeSide;
use App\Enums\VisaCardEventType;
use App\Enums\VisaCardSettlement;
use App\Models\BankAccount;
use App\Models\BankAccountBalance;
use App\Models\BankOperation;
use App\Models\BankTransfer;
use App\Models\Currency;
use App\Models\ExchangeDeal;
use App\Models\ExternalBankMovement;
use App\Models\ExternalTransfer;
use App\Models\InternalTransfer;
use App\Models\VisaCardEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class BankAccountStatement
{
    /**
     * @return array{
     *     account: string,
     *     currency: string,
     *     flag: string,
     *     from: string|null,
     *     to: string|null,
     *     opening: float,
     *     inbound_total: float,
     *     outbound_total: float,
     *     closing: float,
     *     stored: float,
     *     balances: list<array{code: string, flag: string, current: float}>,
     *     rows: list<array{date: string, kind: string, title: string, inbound: float, outbound: float, balance: float}>
     * }|null
     */
    public static function make(?int $accountId, ?int $currencyId, mixed $from = null, mixed $to = null): ?array
    {
        if (! $accountId || ! $currencyId) {
            return null;
        }

        $account = BankAccount::query()->with('bankBranch.bank')->find($accountId);
        $currency = Currency::query()->find($currencyId);

        if (! $account instanceof BankAccount || ! $currency instanceof Currency) {
            return null;
        }

        $fromDate = self::day($from);
        $toDate = self::day($to);
        $balanceRow = BankAccountBalance::query()
            ->where('bank_account_id', $account->id)
            ->where('currency_id', $currency->id)
            ->first();
        $opening = (float) ($balanceRow?->opening_balance ?? 0);
        $lines = self::lines($account, $currency);

        usort($lines, fn (array $left, array $right): int => [$left['at']->timestamp, $left['sort']] <=> [$right['at']->timestamp, $right['sort']]);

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
            'account' => $account->label(),
            'currency' => strtoupper((string) $currency->code),
            'flag' => Currency::flagMarkup((string) $currency->code),
            'from' => $fromDate?->toDateString(),
            'to' => $toDate?->toDateString(),
            'opening' => round($opening, 3),
            'inbound_total' => $inboundTotal,
            'outbound_total' => $outboundTotal,
            'closing' => round($running, 3),
            'stored' => round((float) ($balanceRow?->current_balance ?? 0), 3),
            'balances' => self::storedBalances($account),
            'rows' => $rows,
        ];
    }

    /**
     * @return list<array{at: Carbon, sort: int, kind: string, title: string, delta: float}>
     */
    private static function lines(BankAccount $account, Currency $currency): array
    {
        $lines = [];
        $schema = Schema::connection($account->getConnectionName());
        $lyd = strtoupper((string) $currency->code) === 'LYD';

        if ($schema->hasTable('bank_operations')) {
            $operations = BankOperation::query()
                ->where('bank_account_id', $account->id)
                ->where('currency_id', $currency->id)
                ->with('type')
                ->get();

            foreach ($operations as $operation) {
                $effect = $operation->type?->effect;
                $sign = $effect === BankOperationEffect::Out ? -1 : 1;

                self::push($lines, $operation->operation_date, (int) $operation->id, 'عملية مصرفية', (string) ($operation->type?->name ?? 'عملية مصرفية'), $sign * (float) $operation->amount);
            }
        }

        if ($schema->hasTable('bank_transfers')) {
            $transfers = BankTransfer::query()
                ->where('currency_id', $currency->id)
                ->where(function ($query) use ($account): void {
                    $query->where('from_bank_account_id', $account->id)
                        ->orWhere('to_bank_account_id', $account->id);
                })
                ->with(['fromAccount.bankBranch.bank', 'toAccount.bankBranch.bank'])
                ->get();

            foreach ($transfers as $transfer) {
                $leaving = (int) $transfer->from_bank_account_id === (int) $account->id;
                $other = $leaving ? $transfer->toAccount : $transfer->fromAccount;
                $detail = trim(($transfer->method?->label() ?? '').' '.(string) $transfer->check_number);
                $title = ($leaving ? 'إلى ' : 'من ').($other?->label() ?? 'حساب').($detail !== '' ? ' — '.$detail : '');

                self::push($lines, $transfer->transfer_date, (int) $transfer->id, 'تحويل مصرفي', $title, ($leaving ? -1 : 1) * (float) $transfer->amount);
            }
        }

        if ($lyd && $schema->hasTable('internal_transfers') && $schema->hasColumn('internal_transfers', 'bank_account_id')) {
            self::transferLines($lines, InternalTransfer::class, $account, 'حوالة داخلية');
        }

        if ($lyd && $schema->hasTable('external_transfers') && $schema->hasColumn('external_transfers', 'bank_account_id')) {
            self::transferLines($lines, ExternalTransfer::class, $account, 'حوالة خارجية');
        }

        if ($lyd && $schema->hasTable('exchange_deals') && $schema->hasColumn('exchange_deals', 'account_to_cash') && $schema->hasColumn('exchange_deals', 'bank_account_id')) {
            $deals = ExchangeDeal::query()
                ->where('bank_account_id', $account->id)
                ->where('account_to_cash', true)
                ->where('type', TradeSide::Sell->value)
                ->with('workDay')
                ->get();

            foreach ($deals as $deal) {
                if ($deal->status === DealStatus::Cancelled) {
                    continue;
                }

                self::push(
                    $lines,
                    $deal->workDay?->work_date ?? $deal->created_at,
                    (int) $deal->id,
                    'من حساب إلى كاش',
                    'بيع USD '.$deal->quantity,
                    (float) $deal->lyd_amount,
                );
            }
        }

        if ($lyd && $schema->hasTable('visa_card_events') && $schema->hasColumn('visa_card_events', 'bank_account_id')) {
            $events = VisaCardEvent::query()
                ->where('bank_account_id', $account->id)
                ->with('card')
                ->get();

            foreach ($events as $event) {
                $settlement = $event->settlement instanceof VisaCardSettlement
                    ? $event->settlement
                    : VisaCardSettlement::tryFrom((string) $event->settlement);

                if ($settlement !== VisaCardSettlement::Bank || $event->type === VisaCardEventType::Withdrawal) {
                    continue;
                }

                $type = $event->type instanceof VisaCardEventType
                    ? $event->type
                    : VisaCardEventType::tryFrom((string) $event->type);
                $in = $type === VisaCardEventType::Sale || $type === VisaCardEventType::Cancel;
                $label = $type instanceof VisaCardEventType ? DailyMovementKind::forVisa($type)->label() : 'بطاقة فيزا';

                self::push(
                    $lines,
                    $event->event_date ?? $event->created_at,
                    (int) $event->id,
                    'بطاقة فيزا',
                    trim($label.' — '.(string) $event->card?->code, ' —'),
                    ($in ? 1 : -1) * (float) $event->lyd_amount,
                );
            }
        }

        if ($lyd && $schema->hasTable('external_bank_movements') && $schema->hasColumn('external_bank_movements', 'local_bank_account_id')) {
            $movements = ExternalBankMovement::query()
                ->where('local_bank_account_id', $account->id)
                ->with('externalAccount')
                ->get();

            foreach ($movements as $movement) {
                if ($movement->purpose !== ExternalBankPurpose::Currency) {
                    continue;
                }

                $in = $movement->direction === ExternalBankDirection::Withdrawal;
                $label = $movement->purpose instanceof ExternalBankPurpose && $movement->direction instanceof ExternalBankDirection
                    ? $movement->purpose->label($movement->direction)
                    : 'حساب خارجي';

                self::push(
                    $lines,
                    $movement->movement_date ?? $movement->created_at,
                    (int) $movement->id,
                    'حساب خارجي',
                    trim($label.' — '.(string) $movement->externalAccount?->name, ' —'),
                    ($in ? 1 : -1) * (float) $movement->counter_amount,
                );
            }
        }

        return $lines;
    }

    /**
     * @param  class-string<InternalTransfer|ExternalTransfer>  $model
     * @param  list<array{at: Carbon, sort: int, kind: string, title: string, delta: float}>  $lines
     */
    private static function transferLines(array &$lines, string $model, BankAccount $account, string $kind): void
    {
        $transfers = $model::query()
            ->where('bank_account_id', $account->id)
            ->with('workDay')
            ->get();

        foreach ($transfers as $transfer) {
            if ($transfer->status === InternalTransferStatus::Cancelled) {
                continue;
            }

            if ($transfer->direction !== InternalTransferDirection::Outgoing || $transfer->settlement !== InternalTransferSettlement::Bank) {
                continue;
            }

            self::push(
                $lines,
                $transfer->workDay?->work_date ?? $transfer->created_at,
                (int) $transfer->id,
                $kind,
                'صادرة — '.$transfer->reference,
                (float) $transfer->cash_amount,
            );
        }
    }

    /**
     * @param  list<array{at: Carbon, sort: int, kind: string, title: string, delta: float}>  $lines
     */
    private static function push(array &$lines, mixed $date, int $sort, string $kind, string $title, float $delta): void
    {
        if (abs($delta) < 0.0005 || blank($date)) {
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

    /**
     * @return list<array{code: string, flag: string, current: float}>
     */
    private static function storedBalances(BankAccount $account): array
    {
        $rows = [];

        foreach ($account->balances()->with('currency')->get() as $balance) {
            $code = strtoupper((string) ($balance->currency?->code ?? ''));

            if ($code === '') {
                continue;
            }

            $rows[] = [
                'code' => $code,
                'flag' => Currency::flagMarkup($code),
                'current' => round((float) $balance->current_balance, 3),
            ];
        }

        usort($rows, function (array $left, array $right): int {
            $rank = ['LYD' => 0, 'USD' => 1];

            return ($rank[$left['code']] ?? 9) <=> ($rank[$right['code']] ?? 9);
        });

        return $rows;
    }

    private static function day(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        return Carbon::parse($value)->startOfDay();
    }
}
