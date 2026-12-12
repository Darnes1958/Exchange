<?php

namespace App\Enums;

enum VisaCardEventType: string
{
    case Purchase = 'purchase';
    case Matching = 'matching';
    case Reservation = 'reservation';
    case Deposit = 'deposit';
    case Sale = 'sale';
    case Withdrawal = 'withdrawal';
    case LostFee = 'lost_fee';
    case Cancel = 'cancel';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'شراء',
            self::Matching => 'مطابقة',
            self::Reservation => 'حجز',
            self::Deposit => 'إيداع',
            self::Sale => 'بيع',
            self::Withdrawal => 'سحب',
            self::LostFee => 'بدل فاقد',
            self::Cancel => 'إلغاء',
        };
    }
}
