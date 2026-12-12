<?php

namespace App\Services;

use App\Enums\CustodyMovement;
use App\Enums\DailyMovementKind;
use App\Enums\DealStatus;
use App\Enums\InternalTransferDirection;
use App\Enums\InternalTransferSettlement;
use App\Enums\InternalTransferStatus;
use App\Enums\TradeSide;
use App\Enums\VisaCardEventType;
use App\Enums\VisaCardSettlement;
use App\Enums\VoucherType;
use App\Filament\Resources\DailyMovements\DailyMovementResource;
use App\Models\CashierVault;
use App\Models\CashierVaultBalance;
use App\Models\Currency;
use App\Models\CustodyHandover;
use App\Models\DailyMovement;
use App\Models\ExchangeDeal;
use App\Models\ExternalTransfer;
use App\Models\InternalTransfer;
use App\Models\User;
use App\Models\VisaCardEvent;
use App\Models\VisaSupplierVoucher;
use App\Models\Voucher;
use App\Models\WorkDay;
use App\Support\Numbers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CashierDaySummary
{
    /**
     * @return array{day: ?WorkDay, rows: list<array{code: string, flag: string, custody: float, inbound: float, outbound: float, balance: float}>, movements: Collection<int, DailyMovement>}
     */
    public static function present(User $cashier): array
    {
        $vault = self::vault($cashier);
        $day = WorkDay::current();
        $balances = self::balances($vault);
        $flows = $vault instanceof CashierVault && $day instanceof WorkDay
            ? self::flows($vault, $day)
            : ['custody' => [], 'inbound' => [], 'outbound' => []];

        return [
            'day' => $day,
            'rows' => self::rows($balances, $flows),
            'movements' => $vault instanceof CashierVault && $day instanceof WorkDay
                ? self::movements($vault, $day)
                : collect(),
        ];
    }

    /**
     * @return array{lyd: string, usd: string}
     */
    public static function panel(User $cashier): array
    {
        $balances = self::balances(self::vault($cashier));
        $codes = Currency::query()->whereIn('code', ['LYD', 'USD'])->pluck('id', 'code');

        return [
            'lyd' => Numbers::format($balances[(int) ($codes['LYD'] ?? 0)] ?? 0, 3),
            'usd' => Numbers::format($balances[(int) ($codes['USD'] ?? 0)] ?? 0, 3),
        ];
    }

    private static function vault(User $cashier): ?CashierVault
    {
        $connection = (new CashierVault)->getConnectionName();

        if (! Schema::connection($connection)->hasTable('cashier_vaults')) {
            return null;
        }

        return CashierVault::query()
            ->where('user_id', $cashier->id)
            ->where('is_active', true)
            ->first();
    }

    /**
     * @return array<int, float>
     */
    private static function balances(?CashierVault $vault): array
    {
        if (! $vault instanceof CashierVault || ! Schema::connection($vault->getConnectionName())->hasTable('cashier_vault_balances')) {
            return [];
        }

        $balances = [];

        foreach (CashierVaultBalance::query()->where('cashier_vault_id', $vault->id)->get() as $balance) {
            $balances[(int) $balance->currency_id] = (float) $balance->current_balance;
        }

        return $balances;
    }

    /**
     * @param  array<int, float>  $balances
     * @param  array{custody: array<int, float>, inbound: array<int, float>, outbound: array<int, float>}  $flows
     * @return list<array{code: string, flag: string, custody: float, inbound: float, outbound: float, balance: float}>
     */
    private static function rows(array $balances, array $flows): array
    {
        $ids = collect(array_keys($balances))
            ->merge(array_keys($flows['custody']))
            ->merge(array_keys($flows['inbound']))
            ->merge(array_keys($flows['outbound']))
            ->map(fn (mixed $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->all();

        if ($ids === []) {
            return [];
        }

        $currencies = Currency::query()->whereIn('id', $ids)->get()->keyBy('id');
        $rows = [];

        foreach ($ids as $id) {
            $currency = $currencies->get($id);

            if (! $currency instanceof Currency) {
                continue;
            }

            $custody = (float) ($flows['custody'][$id] ?? 0);
            $inbound = (float) ($flows['inbound'][$id] ?? 0);
            $outbound = (float) ($flows['outbound'][$id] ?? 0);
            $balance = (float) ($balances[$id] ?? 0);
            $custody += $balance - $custody - $inbound + $outbound;

            if (abs($custody) < 0.0005 && abs($inbound) < 0.0005 && abs($outbound) < 0.0005 && abs($balance) < 0.0005) {
                continue;
            }

            $rows[] = [
                'code' => strtoupper((string) $currency->code),
                'flag' => Currency::flagMarkup((string) $currency->code),
                'custody' => round($custody, 3),
                'inbound' => round($inbound, 3),
                'outbound' => round($outbound, 3),
                'balance' => round($balance, 3),
            ];
        }

        usort($rows, function (array $left, array $right): int {
            $rank = ['LYD' => 0, 'USD' => 1];

            return ($rank[$left['code']] ?? 9) <=> ($rank[$right['code']] ?? 9)
                ?: $left['code'] <=> $right['code'];
        });

        return $rows;
    }

    /**
     * @return array{custody: array<int, float>, inbound: array<int, float>, outbound: array<int, float>}
     */
    private static function flows(CashierVault $vault, WorkDay $day): array
    {
        $custody = [];
        $inbound = [];
        $outbound = [];
        $add = function (array &$bucket, int $currencyId, mixed $amount): void {
            $value = (float) $amount;

            if ($currencyId <= 0 || abs($value) < 0.0005) {
                return;
            }

            $bucket[$currencyId] = ($bucket[$currencyId] ?? 0) + $value;
        };

        $schema = Schema::connection($vault->getConnectionName());
        $lydId = (int) Currency::query()->where('code', 'LYD')->value('id');

        if ($schema->hasTable('custody_handovers') && $schema->hasTable('custody_handover_lines')) {
            $handovers = CustodyHandover::query()
                ->where('work_day_id', $day->id)
                ->where('cashier_vault_id', $vault->id)
                ->with('lines')
                ->get();

            foreach ($handovers as $handover) {
                foreach ($handover->lines as $line) {
                    if ($handover->type === CustodyMovement::Issue) {
                        $add($custody, (int) $line->currency_id, $line->amount);

                        continue;
                    }

                    $removed = (float) ($line->variance_amount ?? 0) > 0.0005
                        ? (float) ($line->expected_amount ?? $line->amount)
                        : (float) $line->amount;
                    $add($outbound, (int) $line->currency_id, $removed);
                }
            }
        }

        if ($schema->hasTable('exchange_deals')) {
            $deals = ExchangeDeal::query()
                ->where('work_day_id', $day->id)
                ->where('cashier_vault_id', $vault->id)
                ->get();

            foreach ($deals as $deal) {
                if ($deal->status === DealStatus::Cancelled) {
                    continue;
                }

                if ($deal->account_to_cash) {
                    if ($deal->type === TradeSide::Buy) {
                        $add($outbound, $lydId, $deal->paid_amount ?? $deal->lyd_amount);
                    }

                    continue;
                }

                $paid = (float) ($deal->paid_amount ?? $deal->lyd_amount);

                if ($deal->type === TradeSide::Sell) {
                    $add($outbound, (int) $deal->currency_id, $deal->quantity);
                    $add($inbound, $lydId, $paid);
                } else {
                    $add($outbound, $lydId, $paid);
                    $add($inbound, (int) $deal->currency_id, $deal->quantity);
                }
            }
        }

        self::transfers($schema->hasTable('internal_transfers'), InternalTransfer::class, $vault, $day, $lydId, $add, $inbound, $outbound);
        self::transfers($schema->hasTable('external_transfers'), ExternalTransfer::class, $vault, $day, $lydId, $add, $inbound, $outbound);

        if ($schema->hasTable('vouchers') && $schema->hasTable('daily_movements')) {
            $ids = DailyMovement::query()
                ->where('work_day_id', $day->id)
                ->where('cashier_vault_id', $vault->id)
                ->where('movable_type', (new Voucher)->getMorphClass())
                ->whereIn('kind', [DailyMovementKind::VoucherReceipt->value, DailyMovementKind::VoucherPayment->value])
                ->pluck('movable_id');

            foreach (Voucher::query()->whereIn('id', $ids)->get() as $voucher) {
                if (filled($voucher->exchange_deal_id) || $voucher->isCancelled()) {
                    continue;
                }

                if ($voucher->type === VoucherType::Receipt) {
                    $add($inbound, (int) $voucher->currency_id, $voucher->amount);
                } else {
                    $add($outbound, (int) $voucher->currency_id, $voucher->amount);
                }
            }
        }

        if ($schema->hasTable('visa_card_events')) {
            $events = VisaCardEvent::query()
                ->where('work_day_id', $day->id)
                ->where('cashier_vault_id', $vault->id)
                ->get();

            foreach ($events as $event) {
                if ($event->type === VisaCardEventType::Withdrawal) {
                    continue;
                }

                $cash = ! $event->settlement instanceof VisaCardSettlement || $event->settlement === VisaCardSettlement::Cash;

                if (! $cash) {
                    continue;
                }

                if ($event->type === VisaCardEventType::Sale || $event->type === VisaCardEventType::Cancel) {
                    $add($inbound, $lydId, $event->lyd_amount);

                    continue;
                }

                $add($outbound, $lydId, $event->lyd_amount);
            }
        }

        if ($schema->hasTable('visa_supplier_vouchers') && $schema->hasTable('daily_movements')) {
            $ids = DailyMovement::query()
                ->where('work_day_id', $day->id)
                ->where('cashier_vault_id', $vault->id)
                ->where('movable_type', (new VisaSupplierVoucher)->getMorphClass())
                ->whereIn('kind', [
                    DailyMovementKind::VisaSupplierReceipt->value,
                    DailyMovementKind::VisaSupplierPayment->value,
                ])
                ->pluck('movable_id');

            foreach (VisaSupplierVoucher::query()->whereIn('id', $ids)->get() as $voucher) {
                if ($voucher->isLinkedToCard() || $voucher->isCancelled()) {
                    continue;
                }

                $cash = ! $voucher->settlement instanceof VisaCardSettlement
                    || $voucher->settlement === VisaCardSettlement::Cash;

                if (! $cash) {
                    continue;
                }

                if ($voucher->type === VoucherType::Receipt) {
                    $add($inbound, $lydId, $voucher->amount);
                } else {
                    $add($outbound, $lydId, $voucher->amount);
                }
            }
        }

        return [
            'custody' => $custody,
            'inbound' => $inbound,
            'outbound' => $outbound,
        ];
    }

    /**
     * @param  class-string<InternalTransfer|ExternalTransfer>  $model
     * @param  callable(array<int, float>, int, mixed): void  $add
     * @param  array<int, float>  $inbound
     * @param  array<int, float>  $outbound
     */
    private static function transfers(bool $table, string $model, CashierVault $vault, WorkDay $day, int $lydId, callable $add, array &$inbound, array &$outbound): void
    {
        if (! $table) {
            return;
        }

        $transfers = $model::query()
            ->where('work_day_id', $day->id)
            ->where('cashier_vault_id', $vault->id)
            ->get();

        foreach ($transfers as $transfer) {
            if ($transfer->status === InternalTransferStatus::Cancelled) {
                continue;
            }

            if ($transfer->direction === InternalTransferDirection::Outgoing && $transfer->settlement === InternalTransferSettlement::Bank) {
                continue;
            }

            if ($transfer->direction === InternalTransferDirection::Outgoing) {
                $add($inbound, $lydId, $transfer->cash_amount);
            } else {
                $add($outbound, $lydId, $transfer->cash_amount);
            }
        }
    }

    /**
     * @return Collection<int, DailyMovement>
     */
    private static function movements(CashierVault $vault, WorkDay $day): Collection
    {
        if (! Schema::connection($vault->getConnectionName())->hasTable('daily_movements')) {
            return collect();
        }

        return DailyMovementResource::prepareJournalQuery(
            DailyMovement::query()
                ->where('work_day_id', $day->id)
                ->where('cashier_vault_id', $vault->id)
        )->orderBy('id')->get();
    }
}
