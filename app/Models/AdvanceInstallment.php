<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Models\Concerns\GuardsStatusPermissions;
use App\Models\Concerns\PostsToTreasury;
use App\Support\TreasuryPosting;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvanceInstallment extends Model
{
    use GuardsStatusPermissions, HasFactory, PostsToTreasury;

    protected $fillable = [
        'employee_advance_id',
        'treasury_id',
        'installment_number',
        'due_date',
        'amount',
        'status',
        'paid_date',
        'payroll_item_id',
        'notes',
    ];

    protected $casts = [
        'due_date' => 'date',
        'paid_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(EmployeeAdvance::class, 'employee_advance_id');
    }

    public function payrollItem(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class, 'payroll_item_id');
    }

    protected static function statusPermissions(): array
    {
        return ['paid_manually' => 'manage_advances'];
    }

    /**
     * Only cash repayments go back into a treasury; payroll deductions are already netted
     * out of the payroll payment.
     */
    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if ($this->status !== 'paid_manually' || empty($this->treasury_id)) {
            return null;
        }

        $advance = $this->advance;

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::AdvanceRepayment,
            direction: TransactionDirection::Inflow,
            amount: (float) $this->amount,
            title: "استلام وسداد قسط سلفة نقداً (كاش) - سلفة [{$advance?->advance_number}] للموظف [{$advance?->employee?->name}]",
            description: "القسط رقم {$this->installment_number}",
        );
    }
}
