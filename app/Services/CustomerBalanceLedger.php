<?php

namespace App\Services;

use App\Enums\VoucherType;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerBalance;
use Illuminate\Support\Facades\Schema;

class CustomerBalanceLedger
{
    public static function apply(int $customerId, string $lydAmount, bool $increase): void
    {
        $delta = number_format((float) $lydAmount, 3, '.', '');

        if ((float) $delta === 0.0) {
            return;
        }

        $customer = Customer::query()->find($customerId);

        if (! $customer instanceof Customer || $customer->is_general) {
            return;
        }

        $connection = (new CustomerBalance)->getConnectionName();

        if (! Schema::connection($connection)->hasTable('customer_balances')) {
            return;
        }

        $lyd = Currency::query()->where('code', 'LYD')->first();

        if (! $lyd instanceof Currency) {
            return;
        }

        $balance = CustomerBalance::query()
            ->where('customer_id', $customer->id)
            ->where('currency_id', $lyd->id)
            ->lockForUpdate()
            ->first();

        if (! $balance instanceof CustomerBalance) {
            $balance = new CustomerBalance;
            $balance->customer_id = $customer->id;
            $balance->currency_id = $lyd->id;
            $balance->opening_balance = '0.000';
            $balance->save();
        }

        $current = (float) $balance->current_balance;
        $balance->current_balance = number_format($current + ((float) $delta * ($increase ? 1 : -1)), 3, '.', '');
        $balance->save();
    }

    public static function applyVoucher(int $customerId, string $lydAmount, mixed $type, bool $reverse = false): void
    {
        $type = $type instanceof VoucherType ? $type : VoucherType::tryFrom((string) $type);

        if (! $type instanceof VoucherType) {
            return;
        }

        $increase = $type === VoucherType::Payment;

        if ($reverse) {
            $increase = ! $increase;
        }

        self::apply($customerId, $lydAmount, $increase);
    }
}
