<?php

namespace App\Models;

use App\Enums\VisaCardEventType;
use App\Enums\VisaCardSettlement;
use App\Enums\VisaCardStage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaCardEvent extends CompanyModel
{
    protected $fillable = [
        'visa_card_id',
        'type',
        'stage',
        'event_date',
        'lyd_amount',
        'usd_amount',
        'commission',
        'net_usd',
        'settlement',
        'bank_account_id',
        'sold_to',
        'profit',
        'notes',
        'work_day_id',
        'cashier_vault_id',
        'user_id',
        'user_name',
    ];

    protected function casts(): array
    {
        return [
            'type' => VisaCardEventType::class,
            'stage' => VisaCardStage::class,
            'settlement' => VisaCardSettlement::class,
            'event_date' => 'date',
            'lyd_amount' => 'decimal:3',
            'usd_amount' => 'decimal:3',
            'commission' => 'decimal:3',
            'net_usd' => 'decimal:3',
            'profit' => 'decimal:3',
        ];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(VisaCard::class, 'visa_card_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }
}
