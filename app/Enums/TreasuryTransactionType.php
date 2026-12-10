<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum TreasuryTransactionType: string implements HasLabel, HasColor, HasIcon
{
    // حركات الشركة ورأس المال
    case CapitalDeposit = 'capital_deposit';               // إيداع رأس مال / تمويل مالك (+)
    case OwnerWithdrawal = 'owner_withdrawal';             // مسحوبات أرباح / رأس مال للمالك (-)
    case CompanyExpense = 'company_expense';               // صرف مصروف عام وتشغيلي (-)
    case PayrollPayment = 'payroll_payment';               // صرف مسير رواتب للموظفين (-)
    case AdvanceDisbursement = 'advance_disbursement';     // صرف سلفة لموظف (-)
    case AdvanceRepayment = 'advance_repayment';           // توريد سداد قسط سلفة نقداً (+)

    // حركات عهد ومشاريع العملاء
    case ClientAdvanceDeposit = 'client_advance_deposit'; // استلام وتوريد عهدة من عميل لمشروع (+)
    case ProjectExpensePayout = 'project_expense_payout'; // صرف فاتورة / خامات مشروع من العهدة (-)
    case ProfitTransferOut = 'profit_transfer_out';       // تحويل أرباح أتعاب الإشراف خارجة من خزينة العهد (-)
    case ProfitTransferIn = 'profit_transfer_in';         // استلام أرباح أتعاب الإشراف في خزينة الشركة (+)
    case DesignFeeReceipt = 'design_fee_receipt';         // تحصيل دفعة من رسوم التصميم أو المعاينة: إيراد للشركة مش عهدة (+)

    // التحويلات والتسويات
    case TransferOut = 'transfer_out';                     // تحويل صادر (-)
    case TransferIn = 'transfer_in';                       // تحويل وارد (+)
    case ManualAdjustment = 'manual_adjustment';           // تسوية رصيد (+ أو -)
    case Reversal = 'reversal';                            // قيد عكسي لحركة سابقة (+ أو -)

    public function getLabel(): ?string
    {
        return match ($this) {
            self::CapitalDeposit => 'إيداع رأس مال / تمويل',
            self::OwnerWithdrawal => 'مسحوبات أرباح للمالك',
            self::CompanyExpense => 'صرف مصروف عام للشركة',
            self::PayrollPayment => 'صرف مسير رواتب',
            self::AdvanceDisbursement => 'صرف سلفة موظف',
            self::AdvanceRepayment => 'سداد قسط سلفة نقداً',
            self::ClientAdvanceDeposit => 'استلام دفعة عهدة لمشروع',
            self::ProjectExpensePayout => 'صرف فاتورة مشروع من العهدة',
            self::ProfitTransferOut => 'تحويل أرباح الإشراف من العهدة',
            self::ProfitTransferIn => 'استلام أرباح الإشراف بخزينة الشركة',
            self::DesignFeeReceipt => 'تحصيل رسوم تصميم / معاينة',
            self::TransferOut => 'تحويل صادر',
            self::TransferIn => 'تحويل وارد',
            self::ManualAdjustment => 'تسوية رصيد',
            self::Reversal => 'قيد عكسي',
        };
    }

    public function getColor(): string | array | null
    {
        return match ($this) {
            self::CapitalDeposit, self::ProfitTransferIn, self::ClientAdvanceDeposit, self::AdvanceRepayment, self::TransferIn, self::DesignFeeReceipt => 'success',
            self::OwnerWithdrawal, self::CompanyExpense, self::PayrollPayment, self::AdvanceDisbursement, self::ProjectExpensePayout, self::ProfitTransferOut, self::TransferOut => 'danger',
            self::ManualAdjustment, self::Reversal => 'warning',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::CapitalDeposit, self::ProfitTransferIn, self::DesignFeeReceipt => 'heroicon-o-arrow-down-tray',
            self::ClientAdvanceDeposit => 'heroicon-o-shield-check',
            self::OwnerWithdrawal, self::CompanyExpense, self::PayrollPayment => 'heroicon-o-arrow-up-tray',
            self::ProfitTransferOut => 'heroicon-o-arrow-path',
            self::Reversal => 'heroicon-o-arrow-uturn-left',
            default => 'heroicon-o-banknotes',
        };
    }

    public function isDefaultInflow(): bool
    {
        return in_array($this, [
            self::CapitalDeposit,
            self::ProfitTransferIn,
            self::DesignFeeReceipt,
            self::ClientAdvanceDeposit,
            self::AdvanceRepayment,
            self::TransferIn,
        ]);
    }
}
