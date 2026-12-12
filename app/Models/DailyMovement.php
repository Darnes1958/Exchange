<?php

namespace App\Models;

use App\Enums\DailyMovementActor;
use App\Enums\DailyMovementKind;
use App\Enums\DailyMovementPrefix;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DailyMovement extends CompanyModel
{
    protected $fillable = [
        'work_day_id',
        'branch_id',
        'actor_type',
        'user_id',
        'user_name',
        'cashier_vault_id',
        'prefix',
        'sequence',
        'serial',
        'kind',
        'title',
        'amount',
        'movable_type',
        'movable_id',
    ];

    protected function casts(): array
    {
        return [
            'actor_type' => DailyMovementActor::class,
            'prefix' => DailyMovementPrefix::class,
            'kind' => DailyMovementKind::class,
            'sequence' => 'integer',
            'amount' => 'decimal:3',
        ];
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashierVault(): BelongsTo
    {
        return $this->belongsTo(CashierVault::class);
    }

    public function movable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * عملة الحركة كما تظهر في اليومية: العملة الأجنبية للصرف والحوالة والحساب الخارجي،
     * وعملات العهدة كلها، والدينار لما عداها، والدولار عند سحب الفيزا.
     *
     * @return list<string>
     */
    public function currencyCodes(): array
    {
        $movable = $this->movable;

        if ($movable instanceof ExchangeDeal || $movable instanceof ExternalTransfer || $movable instanceof ExternalBankMovement || $movable instanceof Voucher || $movable instanceof BankTransfer || $movable instanceof BankOperation) {
            $movable->loadMissing('currency');
            $code = strtoupper(trim((string) ($movable->currency?->code ?? '')));

            return $code !== '' ? [$code] : [];
        }

        if ($movable instanceof CustodyHandover) {
            $movable->loadMissing('lines.currency');

            return $movable->lines
                ->map(fn (CustodyHandoverLine $line): string => strtoupper(trim((string) ($line->currency?->code ?? ''))))
                ->filter(fn (string $code): bool => $code !== '')
                ->unique()
                ->values()
                ->all();
        }

        if ($movable instanceof VisaCard) {
            return [$this->kind === DailyMovementKind::VisaWithdrawal ? 'USD' : 'LYD'];
        }

        if ($movable instanceof InternalTransfer) {
            return ['LYD'];
        }

        if (
            $movable instanceof AtmWithdrawal
            || $movable instanceof AtmCashDelivery
            || $movable instanceof AtmOfficeSettlement
            || $movable instanceof AtmExternalFunding
            || $movable instanceof AtmBankFee
            || in_array($this->kind, [
                DailyMovementKind::AtmWithdrawal,
                DailyMovementKind::AtmCashDelivery,
                DailyMovementKind::AtmOfficeSettlement,
                DailyMovementKind::AtmExternalFunding,
                DailyMovementKind::AtmBankFee,
            ], true)
        ) {
            if ($movable instanceof AtmExternalFunding && $movable->currency) {
                return [(string) $movable->currency->code];
            }

            return ['USD'];
        }

        return [];
    }

    public function currencyFlagHtml(): string
    {
        $codes = $this->currencyCodes();

        if ($codes === []) {
            return '—';
        }

        return '<span style="display:inline-flex;align-items:center;gap:0.5rem;">'.collect($codes)
            ->map(fn (string $code): string => Currency::flagMarkup($code))
            ->implode('').'</span>';
    }
}
