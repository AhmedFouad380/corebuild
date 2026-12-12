<?php

namespace App\Models;

use App\Exceptions\BusinessRuleException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_id',
        'employee_id',
        'basic_salary',
        'housing_allowance',
        'transportation_allowance',
        'other_allowances',
        'total_gross_salary',
        'bonus_amount',
        'bonus_reason',
        'fixed_deductions',
        'penalties_amount',
        'penalties_reason',
        'advance_deduction',
        'net_salary',
        'status',
        'paid_at',
        'payment_method',
        'payment_receipt',
        'notes',
    ];

    protected $casts = [
        'basic_salary' => 'decimal:2',
        'housing_allowance' => 'decimal:2',
        'transportation_allowance' => 'decimal:2',
        'other_allowances' => 'decimal:2',
        'total_gross_salary' => 'decimal:2',
        'bonus_amount' => 'decimal:2',
        'fixed_deductions' => 'decimal:2',
        'penalties_amount' => 'decimal:2',
        'advance_deduction' => 'decimal:2',
        'net_salary' => 'decimal:2',
        'paid_at' => 'date',
    ];

    protected static function booted(): void
    {
        // A paid payroll is closed: its lines can't change after the money has left the treasury.
        $guard = function ($item) {
            if ($item->payroll?->status === 'paid') {
                throw BusinessRuleException::locked('لا يمكن تعديل أو حذف بنود مسير رواتب تم صرفه.');
            }
        };

        static::saving($guard);
        static::deleting($guard);

        // Its advance installments go back to waiting for the next payroll.
        static::deleting(function (PayrollItem $item) {
            AdvanceInstallment::where('payroll_item_id', $item->id)->where('status', 'pending')->update(['payroll_item_id' => null]);
        });
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /** Basic salary plus every allowance column. */
    public function allowancesTotal(): float
    {
        return round((float) $this->housing_allowance + (float) $this->transportation_allowance + (float) $this->other_allowances, 2);
    }

    /** Fixed deductions, penalties and advance installments together. */
    public function deductionsTotal(): float
    {
        return round((float) $this->fixed_deductions + (float) $this->penalties_amount + (float) $this->advance_deduction, 2);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(AdvanceInstallment::class, 'payroll_item_id');
    }

    public function recalculateNetSalary(): void
    {
        $this->total_gross_salary = (float) $this->basic_salary + (float) $this->housing_allowance + (float) $this->transportation_allowance + (float) $this->other_allowances;
        $totalEarned = $this->total_gross_salary + (float) $this->bonus_amount;
        $totalDeducted = (float) $this->fixed_deductions + (float) $this->penalties_amount + (float) $this->advance_deduction;
        $this->net_salary = max(0, $totalEarned - $totalDeducted);
        $this->saveQuietly();
    }
}
