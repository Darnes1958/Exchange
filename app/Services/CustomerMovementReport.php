<?php

namespace App\Services;

use App\Enums\DealStatus;
use App\Enums\TradeSide;
use App\Enums\VoucherType;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerBalance;
use App\Models\ExchangeDeal;
use App\Models\MainVault;
use App\Models\Voucher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CustomerMovementReport
{
    /**
     * @return array{
     *     customer: array{id: int, name: string, phone: string|null},
     *     from: string|null,
     *     to: string|null,
     *     opening: float,
     *     closing: float,
     *     stored: float|null,
     *     debit_total: float,
     *     credit_total: float,
     *     balances: list<array{currency: string, opening: float, current: float}>,
     *     rows: list<array{date: string, serial: string|null, kind: string, title: string, currency: string|null, quantity: float|null, rate: float|null, debit: float, credit: float, balance: float}>
     * }|null
     */
    public static function make(?int $customerId, mixed $from = null, mixed $to = null): ?array
    {
        if (! $customerId) {
            return null;
        }

        $customer = Customer::query()->find($customerId);

        if (! $customer instanceof Customer || $customer->is_general) {
            return null;
        }

        $fromDate = self::date($from)?->startOfDay();
        $toDate = self::date($to)?->endOfDay();
        $movements = self::movements($customer);

        $opening = self::carriedLyd($customer);

        foreach ($movements as $movement) {
            if ($fromDate instanceof Carbon && $movement['at']->toDateString() < $fromDate->toDateString()) {
                $opening = round($opening + $movement['delta'], 3);
            }
        }

        $rows = [];
        $balance = $opening;
        $debitTotal = 0.0;
        $creditTotal = 0.0;

        foreach ($movements as $movement) {
            if ($fromDate instanceof Carbon && $movement['at']->toDateString() < $fromDate->toDateString()) {
                continue;
            }

            if ($toDate instanceof Carbon && $movement['at']->toDateString() > $toDate->toDateString()) {
                continue;
            }

            $debit = $movement['delta'] > 0 ? round($movement['delta'], 3) : 0.0;
            $credit = $movement['delta'] < 0 ? round(abs($movement['delta']), 3) : 0.0;
            $balance = round($balance + $movement['delta'], 3);
            $debitTotal = round($debitTotal + $debit, 3);
            $creditTotal = round($creditTotal + $credit, 3);

            $rows[] = [
                'date' => $movement['at']->toDateString(),
                'serial' => $movement['serial'],
                'kind' => $movement['kind'],
                'title' => $movement['title'],
                'currency' => $movement['currency'],
                'quantity' => $movement['quantity'],
                'rate' => $movement['rate'],
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
            ];
        }

        return [
            'customer' => [
                'id' => (int) $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
            ],
            'from' => $fromDate?->toDateString(),
            'to' => $toDate?->toDateString(),
            'opening' => $opening,
            'closing' => $balance,
            'stored' => self::currentLyd($customer),
            'debit_total' => $debitTotal,
            'credit_total' => $creditTotal,
            'balances' => self::balances($customer),
            'rows' => $rows,
        ];
    }

    /**
     * @return list<array{
     *     at: Carbon,
     *     sort: int,
     *     serial: string|null,
     *     kind: string,
     *     title: string,
     *     currency: string|null,
     *     quantity: float|null,
     *     rate: float|null,
     *     delta: float
     * }>
     */
    private static function movements(Customer $customer): array
    {
        $items = collect()
            ->concat(self::deals($customer))
            ->concat(self::vouchers($customer))
            ->sortBy(fn (array $row): string => $row['at']->toDateString()
                .'-'.$row['sort']
                .'-'.str_pad((string) $row['id'], 10, '0', STR_PAD_LEFT))
            ->values();

        return $items->map(function (array $row): array {
            unset($row['id']);

            return $row;
        })->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function deals(Customer $customer): Collection
    {
        if (! self::hasTable('exchange_deals')) {
            return collect();
        }

        return ExchangeDeal::query()
            ->with(self::withSerial(['currency']))
            ->where('customer_id', $customer->id)
            ->where('status', DealStatus::Posted->value)
            ->orderBy('id')
            ->get()
            ->map(function (ExchangeDeal $deal): array {
                $sell = $deal->type === TradeSide::Sell;
                $code = $deal->currency?->code;
                $quantity = round((float) $deal->quantity, 3);
                $rate = round((float) $deal->rate, 6);
                $lyd = round((float) $deal->lyd_amount, 3);

                return [
                    'id' => (int) $deal->id,
                    'at' => Carbon::parse($deal->created_at),
                    'sort' => 1,
                    'serial' => $deal->relationLoaded('dailyMovement') ? $deal->dailyMovement?->serial : null,
                    'kind' => $sell ? 'بيع' : 'شراء',
                    'title' => trim(($sell ? 'بيع' : 'شراء').' '.($code ?? '').' '.$quantity),
                    'currency' => $code,
                    'quantity' => $quantity,
                    'rate' => $rate,
                    'delta' => $sell ? $lyd : round(-$lyd, 3),
                ];
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function vouchers(Customer $customer): Collection
    {
        if (! self::hasTable('vouchers')) {
            return collect();
        }

        return Voucher::query()
            ->with(self::withSerial(['currency']))
            ->where('customer_id', $customer->id)
            ->orderBy('id')
            ->get()
            ->map(function (Voucher $voucher): array {
                $payment = $voucher->type === VoucherType::Payment;
                $code = $voucher->currency?->code;
                $amount = round((float) $voucher->amount, 3);
                $rate = round((float) $voucher->rate, 6);
                $lyd = round((float) $voucher->lyd_amount, 3);
                $kind = $payment ? 'دفع' : 'قبض';
                $title = $kind.' '.$amount.' '.($code ?? '');

                if (filled($voucher->exchange_deal_id)) {
                    $title .= ' عن عملية رقم '.$voucher->exchange_deal_id;
                }

                return [
                    'id' => (int) $voucher->id,
                    'at' => Carbon::parse($voucher->voucher_date?->toDateString() ?? $voucher->created_at)->startOfDay(),
                    'sort' => 2,
                    'serial' => $voucher->relationLoaded('dailyMovement') ? $voucher->dailyMovement?->serial : null,
                    'kind' => $kind,
                    'title' => $title,
                    'currency' => $code,
                    'quantity' => $amount,
                    'rate' => $rate,
                    'delta' => $payment ? $lyd : round(-$lyd, 3),
                ];
            });
    }

    /**
     * @return list<array{currency: string, opening: float, current: float}>
     */
    private static function balances(Customer $customer): array
    {
        if (! self::hasTable('customer_balances')) {
            return [];
        }

        return $customer->balances()
            ->with('currency')
            ->get()
            ->map(fn (CustomerBalance $balance): array => [
                'currency' => $balance->currency instanceof Currency
                    ? trim($balance->currency->code.' — '.$balance->currency->name)
                    : '—',
                'opening' => round((float) $balance->opening_balance, 3),
                'current' => round((float) $balance->current_balance, 3),
            ])
            ->all();
    }

    private static function carriedLyd(Customer $customer): float
    {
        $lyd = self::lyd();

        if (! $lyd instanceof Currency || ! self::hasTable('customer_balances')) {
            return 0.0;
        }

        return round((float) CustomerBalance::query()
            ->where('customer_id', $customer->id)
            ->where('currency_id', $lyd->id)
            ->value('opening_balance'), 3);
    }

    private static function currentLyd(Customer $customer): ?float
    {
        $lyd = self::lyd();

        if (! $lyd instanceof Currency || ! self::hasTable('customer_balances')) {
            return null;
        }

        $value = CustomerBalance::query()
            ->where('customer_id', $customer->id)
            ->where('currency_id', $lyd->id)
            ->value('current_balance');

        return $value === null ? null : round((float) $value, 3);
    }

    private static function lyd(): ?Currency
    {
        return Currency::query()->where('code', 'LYD')->first();
    }

    private static function date(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        return Carbon::parse($raw);
    }

    /**
     * @param  list<string>  $relations
     * @return list<string>
     */
    private static function withSerial(array $relations): array
    {
        if (self::hasTable('daily_movements')) {
            $relations[] = 'dailyMovement';
        }

        return $relations;
    }

    private static function hasTable(string $table): bool
    {
        $connection = (new MainVault)->getConnectionName();

        if (is_string($connection) && $connection !== '') {
            return Schema::connection($connection)->hasTable($table);
        }

        return Schema::hasTable($table);
    }
}
