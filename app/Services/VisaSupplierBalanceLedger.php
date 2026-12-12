<?php

namespace App\Services;

use App\Enums\VoucherType;
use App\Models\Currency;
use App\Models\VisaSupplier;
use App\Models\VisaSupplierBalance;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class VisaSupplierBalanceLedger
{
    /**
     * الرصيد الموجب = مستحق لزبون الفيزا علينا.
     */
    public static function apply(int $supplierId, string $lydAmount, bool $increase): void
    {
        $delta = number_format((float) $lydAmount, 3, '.', '');

        if ((float) $delta === 0.0) {
            return;
        }

        $supplier = VisaSupplier::query()->find($supplierId);

        if (! $supplier instanceof VisaSupplier || $supplier->is_general) {
            return;
        }

        $connection = (new VisaSupplierBalance)->getConnectionName();

        if (! Schema::connection($connection)->hasTable('visa_supplier_balances')) {
            return;
        }

        $lyd = Currency::query()->where('code', 'LYD')->first();

        if (! $lyd instanceof Currency) {
            throw ValidationException::withMessages([
                'amount' => 'الدينار الليبي غير معرّف.',
            ]);
        }

        $balance = VisaSupplierBalance::query()
            ->where('visa_supplier_id', $supplier->id)
            ->where('currency_id', $lyd->id)
            ->lockForUpdate()
            ->first();

        if (! $balance instanceof VisaSupplierBalance) {
            $balance = new VisaSupplierBalance;
            $balance->visa_supplier_id = $supplier->id;
            $balance->currency_id = $lyd->id;
            $balance->opening_balance = '0.000';
            $balance->current_balance = '0.000';
        }

        $current = (float) $balance->current_balance;
        $balance->current_balance = number_format($current + ((float) $delta * ($increase ? 1 : -1)), 3, '.', '');
        $balance->save();
    }

    public static function applyVoucher(int $supplierId, string $lydAmount, mixed $type, bool $reverse = false): void
    {
        $type = $type instanceof VoucherType ? $type : VoucherType::tryFrom((string) $type);

        if (! $type instanceof VoucherType) {
            return;
        }

        // الدفع يقلّل المستحق عليه، والقبض يزيده.
        $increase = $type === VoucherType::Receipt;

        if ($reverse) {
            $increase = ! $increase;
        }

        self::apply($supplierId, $lydAmount, $increase);
    }

    public static function applyPurchase(int $supplierId, string $purchasePrice, string $paidAmount, bool $reverse = false): void
    {
        // ثمن البطاقة يُثبت مستحقاً للزبون، والمدفوع يسدّد منه.
        self::apply($supplierId, $purchasePrice, ! $reverse);
        self::apply($supplierId, $paidAmount, $reverse);
    }

    public static function currentLyd(int $supplierId): string
    {
        $lydId = Currency::query()->where('code', 'LYD')->value('id');

        if (! $lydId) {
            return '0.000';
        }

        return number_format((float) (VisaSupplierBalance::query()
            ->where('visa_supplier_id', $supplierId)
            ->where('currency_id', $lydId)
            ->value('current_balance') ?? 0), 3, '.', '');
    }
}
