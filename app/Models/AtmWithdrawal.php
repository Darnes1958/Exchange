<?php

namespace App\Models;

use App\Enums\AtmAssigneeType;
use App\Enums\AtmWithdrawalStatus;
use App\Models\Concerns\HasDailyMovements;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AtmWithdrawal extends CompanyModel
{
    use HasDailyMovements;

    protected $fillable = [
        'work_day_id',
        'day_number',
        'atm_machine_id',
        'atm_bank_account_id',
        'withdrawal_date',
        'lyd_amount',
        'rate',
        'usd_amount',
        'our_fee_rate',
        'bank_fee_rate',
        'our_fee_usd',
        'bank_fee_usd',
        'net_payable_usd',
        'profit_usd',
        'payable_remaining_usd',
        'assignee_type',
        'branch_id',
        'external_office_id',
        'status',
        'user_id',
        'user_name',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'day_number' => 'integer',
            'withdrawal_date' => 'date',
            'lyd_amount' => 'decimal:3',
            'rate' => 'decimal:6',
            'usd_amount' => 'decimal:3',
            'our_fee_rate' => 'decimal:3',
            'bank_fee_rate' => 'decimal:3',
            'our_fee_usd' => 'decimal:3',
            'bank_fee_usd' => 'decimal:3',
            'net_payable_usd' => 'decimal:3',
            'profit_usd' => 'decimal:3',
            'payable_remaining_usd' => 'decimal:3',
            'assignee_type' => AtmAssigneeType::class,
            'status' => AtmWithdrawalStatus::class,
        ];
    }

    public function label(): string
    {
        return 'سحبة رقم '.(int) $this->day_number;
    }

    public function workDay(): BelongsTo
    {
        return $this->belongsTo(WorkDay::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(AtmMachine::class, 'atm_machine_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(AtmBankAccount::class, 'atm_bank_account_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function externalOffice(): BelongsTo
    {
        return $this->belongsTo(ExternalOffice::class);
    }

    public function cashDeliveries(): HasMany
    {
        return $this->hasMany(AtmCashDelivery::class);
    }

    public function officeSettlements(): HasMany
    {
        return $this->hasMany(AtmOfficeSettlement::class);
    }

    public function bankFee(): HasOne
    {
        return $this->hasOne(AtmBankFee::class);
    }

    public function settlesByCash(): bool
    {
        $type = $this->assigneeType();

        return $type instanceof AtmAssigneeType && $type->settlesByCash();
    }

    public function assigneeLabel(): string
    {
        return match ($this->assigneeType()) {
            AtmAssigneeType::Branch => 'فرعنا'.($this->branch?->name ? ' — '.$this->branch->name : ''),
            AtmAssigneeType::ExternalOffice => (string) ($this->externalOffice?->name ?? 'مكتب خارجي'),
            AtmAssigneeType::Customer => 'زبون عام',
            default => '—',
        };
    }

    public function assigneeType(): ?AtmAssigneeType
    {
        return $this->assignee_type instanceof AtmAssigneeType
            ? $this->assignee_type
            : AtmAssigneeType::tryFrom((string) $this->assignee_type);
    }
}
