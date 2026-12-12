<?php

namespace App\Models;

use App\Enums\VisaCardSettlement;
use App\Enums\VisaCardStage;
use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaCard extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'code',
        'visa_bank_id',
        'visa_bank_branch_id',
        'account_number',
        'card_number',
        'holder_name',
        'holder_identity',
        'holder_phone',
        'national_id',
        'visa_supplier_id',
        'purchase_usd_balance',
        'usd_balance',
        'purchase_price',
        'paid_amount',
        'purchase_settlement',
        'purchase_bank_account_id',
        'total_cost',
        'stage',
        'work_day_id',
        'cashier_vault_id',
        'user_id',
        'user_name',
        'sold_to',
        'sale_price',
        'profit',
        'sold_at',
        'withdraw_amount',
        'withdraw_commission',
        'withdraw_net',
        'usd_unit_cost',
        'withdrawn_at',
        'notes',
        'delivered_at',
        'returned_at',
    ];

    protected function casts(): array
    {
        return [
            'stage' => VisaCardStage::class,
            'purchase_usd_balance' => 'decimal:3',
            'usd_balance' => 'decimal:3',
            'purchase_price' => 'decimal:3',
            'paid_amount' => 'decimal:3',
            'purchase_settlement' => VisaCardSettlement::class,
            'total_cost' => 'decimal:3',
            'sale_price' => 'decimal:3',
            'profit' => 'decimal:3',
            'sold_at' => 'datetime',
            'withdraw_amount' => 'decimal:3',
            'withdraw_commission' => 'decimal:3',
            'withdraw_net' => 'decimal:3',
            'usd_unit_cost' => 'decimal:6',
            'withdrawn_at' => 'datetime',
            'delivered_at' => 'date',
            'returned_at' => 'date',
        ];
    }

    public function isReturned(): bool
    {
        return filled($this->returned_at);
    }

    public function isDelivered(): bool
    {
        return filled($this->delivered_at) || $this->isReturned();
    }

    public function blocksOperations(): bool
    {
        return $this->isReturned() || $this->stage === VisaCardStage::Cancelled;
    }

    public function deliveryStatusLabel(): string
    {
        if ($this->isReturned()) {
            return 'مرجعة بتاريخ '.$this->returned_at?->format('Y-m-d');
        }

        if (filled($this->delivered_at)) {
            return 'مسلمة بتاريخ '.$this->delivered_at?->format('Y-m-d');
        }

        return 'لم تسلم';
    }

    /**
     * @return 'pending'|'delivered'|'returned'
     */
    public function handoverStatus(): string
    {
        if ($this->isReturned()) {
            return 'returned';
        }

        if (filled($this->delivered_at)) {
            return 'delivered';
        }

        return 'pending';
    }

    public function handoverDate(): ?string
    {
        if ($this->isReturned()) {
            return $this->returned_at?->format('Y-m-d');
        }

        return $this->delivered_at?->format('Y-m-d');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(VisaBank::class, 'visa_bank_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(VisaBankBranch::class, 'visa_bank_branch_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(VisaSupplier::class, 'visa_supplier_id');
    }

    public function purchaseBankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'purchase_bank_account_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(VisaCardEvent::class);
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function cashierVault(): BelongsTo
    {
        return $this->belongsTo(CashierVault::class);
    }

    public function maskedNumber(): string
    {
        $number = preg_replace('/\D+/', '', (string) $this->card_number) ?? '';

        if (strlen($number) !== 16) {
            return (string) $this->card_number;
        }

        return substr($number, 0, 4).' **** **** '.substr($number, -4);
    }

    public function canMatch(): bool
    {
        return ! $this->blocksOperations() && $this->stage === VisaCardStage::New;
    }

    public function canReserve(): bool
    {
        return ! $this->blocksOperations() && $this->stage === VisaCardStage::Matching;
    }

    public function canDeposit(): bool
    {
        return ! $this->blocksOperations() && $this->stage === VisaCardStage::Reserved;
    }

    public function canSell(): bool
    {
        return ! $this->blocksOperations()
            && $this->stage instanceof VisaCardStage
            && $this->stage->isOpen();
    }

    public function canWithdraw(): bool
    {
        return $this->canSell() && (float) $this->usd_balance > 0;
    }

    /**
     * بدل الفاقد رسوم مستقلة عن تسلسل المراحل، ومتاح في أي مرحلة ما عدا الملغاة/المرجعة.
     */
    public function canChargeLostFee(): bool
    {
        return ! $this->isReturned() && $this->stage !== VisaCardStage::Cancelled;
    }
}
