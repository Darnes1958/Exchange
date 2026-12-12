<?php

namespace App\Enums;

enum DailyMovementKind: string
{
    case CustodyIssue = 'custody_issue';
    case CustodyReturn = 'custody_return';
    case VoucherReceipt = 'voucher_receipt';
    case VoucherPayment = 'voucher_payment';
    case ExchangeDeal = 'exchange_deal';
    case ExchangeDealCancel = 'exchange_deal_cancel';
    case InternalTransfer = 'internal_transfer';
    case InternalTransferReceive = 'internal_transfer_receive';
    case InternalTransferCancel = 'internal_transfer_cancel';
    case ExternalTransfer = 'external_transfer';
    case ExternalTransferReceive = 'external_transfer_receive';
    case ExternalTransferCancel = 'external_transfer_cancel';
    case VisaPurchase = 'visa_purchase';
    case VisaMatching = 'visa_matching';
    case VisaReservation = 'visa_reservation';
    case VisaDeposit = 'visa_deposit';
    case VisaSale = 'visa_sale';
    case VisaWithdrawal = 'visa_withdrawal';
    case VisaLostFee = 'visa_lost_fee';
    case VisaCancel = 'visa_cancel';
    case VoucherCancel = 'voucher_cancel';
    case ExternalBankDeposit = 'external_bank_deposit';
    case ExternalBankWithdrawal = 'external_bank_withdrawal';
    case BankTransfer = 'bank_transfer';
    case BankOperation = 'bank_operation';
    case AtmWithdrawal = 'atm_withdrawal';
    case AtmCashDelivery = 'atm_cash_delivery';
    case AtmOfficeSettlement = 'atm_office_settlement';
    case AtmExternalFunding = 'atm_external_funding';
    case AtmBankFee = 'atm_bank_fee';
    case VisaSupplierPayment = 'visa_supplier_payment';
    case VisaSupplierReceipt = 'visa_supplier_receipt';
    case VisaSupplierVoucherCancel = 'visa_supplier_voucher_cancel';

    public function label(): string
    {
        return match ($this) {
            self::CustodyIssue => 'تسليم عهدة',
            self::CustodyReturn => 'استلام عهدة',
            self::VoucherReceipt => 'إيصال قبض',
            self::VoucherPayment => 'إيصال دفع',
            self::ExchangeDeal => 'صرف عملة',
            self::ExchangeDealCancel => 'إلغاء صرف',
            self::InternalTransfer => 'حوالة داخلية',
            self::InternalTransferReceive => 'استلام حوالة داخلية',
            self::InternalTransferCancel => 'إلغاء حوالة داخلية',
            self::ExternalTransfer => 'حوالة خارجية',
            self::ExternalTransferReceive => 'استلام حوالة خارجية',
            self::ExternalTransferCancel => 'إلغاء حوالة خارجية',
            self::VisaPurchase => 'شراء فيزا',
            self::VisaMatching => 'مطابقة فيزا',
            self::VisaReservation => 'حجز فيزا',
            self::VisaDeposit => 'إيداع فيزا',
            self::VisaSale => 'بيع فيزا',
            self::VisaWithdrawal => 'سحب فيزا',
            self::VisaLostFee => 'بدل فاقد فيزا',
            self::VisaCancel => 'إلغاء فيزا',
            self::VoucherCancel => 'إلغاء إيصال',
            self::ExternalBankDeposit => 'إيداع حساب خارجي',
            self::ExternalBankWithdrawal => 'سحب حساب خارجي',
            self::BankTransfer => 'تحويل مصرفي',
            self::BankOperation => 'عملية مصرفية',
            self::AtmWithdrawal => 'سحبة',
            self::AtmCashDelivery => 'تسليم سحبة',
            self::AtmOfficeSettlement => 'تحويل لمكتب من حساب ماكينة',
            self::AtmExternalFunding => 'تغذية حساب ماكينة خارجي',
            self::AtmBankFee => 'عمولة مصرف سحبة',
            self::VisaSupplierPayment => 'دفع زبون فيزا',
            self::VisaSupplierReceipt => 'قبض زبون فيزا',
            self::VisaSupplierVoucherCancel => 'إلغاء إيصال زبون فيزا',
        };
    }

    public static function forVisa(VisaCardEventType $type): self
    {
        return match ($type) {
            VisaCardEventType::Purchase => self::VisaPurchase,
            VisaCardEventType::Matching => self::VisaMatching,
            VisaCardEventType::Reservation => self::VisaReservation,
            VisaCardEventType::Deposit => self::VisaDeposit,
            VisaCardEventType::Sale => self::VisaSale,
            VisaCardEventType::Withdrawal => self::VisaWithdrawal,
            VisaCardEventType::LostFee => self::VisaLostFee,
            VisaCardEventType::Cancel => self::VisaCancel,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
