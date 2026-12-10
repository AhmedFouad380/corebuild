<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\GuardsStatusPermissions;
use App\Models\Concerns\PostsToTreasury;
use App\Support\TreasuryPosting;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Payroll extends Model
{
    use HasFactory, SoftDeletes, PostsToTreasury, GuardsStatusPermissions;

    /** Set while markAsPaid() runs: it is the only way a payroll becomes "paid". */
    private bool $settling = false;

    protected $fillable = [
        'reference_number',
        'treasury_id',
        'title',
        'month',
        'year',
        'payment_date',
        'total_basic_salaries',
        'total_allowances',
        'total_bonuses',
        'total_deductions',
        'total_advance_deductions',
        'net_total',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected $casts = [
        'month' => 'integer',
        'year' => 'integer',
        'payment_date' => 'date',
        'total_basic_salaries' => 'decimal:2',
        'total_allowances' => 'decimal:2',
        'total_bonuses' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'total_advance_deductions' => 'decimal:2',
        'net_total' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($payroll) {
            if (empty($payroll->reference_number)) {
                $payroll->reference_number = 'PAY-' . sprintf('%04d%02d', $payroll->year, $payroll->month);
            }
            if (empty($payroll->created_by) && auth()->check()) {
                $payroll->created_by = auth()->id();
            }
            if (empty($payroll->treasury_id)) {
                $mainTreasury = Treasury::getCompanyMainTreasury();
                if ($mainTreasury) {
                    $payroll->treasury_id = $mainTreasury->id;
                }
            }
        });

        static::updating(function ($payroll) {
            if (! $payroll->isDirty('status')) {
                return;
            }
            if ($payroll->getOriginal('status') === 'paid') {
                throw BusinessRuleException::locked('لا يمكن تغيير حالة مسير رواتب تم صرفه.');
            }
            if ($payroll->status === 'paid' && ! $payroll->settling) {
                throw BusinessRuleException::locked('استخدم إجراء "اعتماد وصرف" لصرف المسير، حتى تتم تسوية أقساط السلف وقيد الصرف بالخزينة.');
            }
        });

        static::creating(function ($payroll) {
            if ($payroll->status === 'paid') {
                throw BusinessRuleException::locked('لا يمكن إنشاء مسير رواتب بحالة "تم الصرف". أنشئه كمسودة ثم استخدم إجراء "اعتماد وصرف".');
            }
        });

        static::deleting(function ($payroll) {
            if ($payroll->status === 'paid') {
                throw BusinessRuleException::locked('لا يمكن حذف مسير رواتب تم صرفه.');
            }
        });
    }

    public function treasury(): BelongsTo
    {
        return $this->belongsTo(Treasury::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class, 'payroll_id');
    }

    /**
     * Generate payroll items for all active employees with salary profile
     */
    public function generateForEmployees(): void
    {
        $salaryProfiles = UserSalaryProfile::with('user')
            ->where('is_active', true)
            ->get();

        $targetPeriod = \Carbon\Carbon::createFromDate($this->year, $this->month, 1);

        foreach ($salaryProfiles as $profile) {
            // Check if already in this payroll
            $existingItem = $this->items()->where('user_id', $profile->user_id)->first();
            if ($existingItem) {
                continue;
            }

            // Find due advance installment for this user for this month/year or previous unpaid pending
            $dueInstallment = AdvanceInstallment::whereHas('advance', function ($q) use ($profile) {
                $q->where('user_id', $profile->user_id)
                  ->whereIn('status', ['approved', 'disbursed']);
            })
            ->where('status', 'pending')
            ->whereYear('due_date', '<=', $this->year)
            ->whereMonth('due_date', '<=', $this->month)
            ->orderBy('due_date', 'asc')
            ->first();

            $advanceDeduction = $dueInstallment ? (float) $dueInstallment->amount : 0.00;

            $basic = (float) $profile->basic_salary;
            $housing = (float) $profile->housing_allowance;
            $transport = (float) $profile->transportation_allowance;
            $other = (float) $profile->other_allowances;
            $fixedDeductions = (float) $profile->fixed_deductions;
            $gross = $basic + $housing + $transport + $other;
            $net = max(0, $gross - $fixedDeductions - $advanceDeduction);

            $item = $this->items()->create([
                'user_id' => $profile->user_id,
                'basic_salary' => $basic,
                'housing_allowance' => $housing,
                'transportation_allowance' => $transport,
                'other_allowances' => $other,
                'total_gross_salary' => $gross,
                'bonus_amount' => 0.00,
                'fixed_deductions' => $fixedDeductions,
                'penalties_amount' => 0.00,
                'advance_deduction' => $advanceDeduction,
                'net_salary' => $net,
                'status' => 'pending',
            ]);

            // Link installment if exists
            if ($dueInstallment) {
                $dueInstallment->payroll_item_id = $item->id;
                $dueInstallment->save();
            }
        }

        $this->recalculateTotals();
    }

    /**
     * Recalculate totals from items
     */
    public function recalculateTotals(): void
    {
        $this->total_basic_salaries = $this->items()->sum('basic_salary');
        $this->total_allowances = $this->items()->sum('housing_allowance') + $this->items()->sum('transportation_allowance') + $this->items()->sum('other_allowances');
        $this->total_bonuses = $this->items()->sum('bonus_amount');
        $this->total_deductions = $this->items()->sum('fixed_deductions') + $this->items()->sum('penalties_amount');
        $this->total_advance_deductions = $this->items()->sum('advance_deduction');
        $this->net_total = $this->items()->sum('net_salary');
        $this->saveQuietly();
    }

    /**
     * Mark payroll as paid, post the payment to the treasury and settle linked installments.
     * Runs in one database transaction: if the treasury can't cover it, nothing changes.
     */
    public function markAsPaid(): void
    {
        DB::transaction(function () {
            $this->recalculateTotals();

            $this->settling = true;
            try {
                $this->status = 'paid';
                $this->payment_date = now();
                $this->save(); // checks pay_payroll and posts the payment (PostsToTreasury)
            } finally {
                $this->settling = false;
            }

            foreach ($this->items as $item) {
                $item->status = 'paid';
                $item->paid_at = now();
                $item->saveQuietly();

                // Settle linked installments
                $installments = AdvanceInstallment::where('payroll_item_id', $item->id)->get();
                foreach ($installments as $installment) {
                    $installment->status = 'deducted_from_payroll';
                    $installment->paid_date = now();
                    $installment->save();

                    if ($advance = $installment->advance) {
                        $advance->recalculateBalance();
                    }
                }
            }
        });
    }

    protected static function statusPermissions(): array
    {
        return [
            'approved' => 'approve_payroll',
            'paid' => 'pay_payroll',
        ];
    }

    public function toTreasuryPosting(): ?TreasuryPosting
    {
        if ($this->status !== 'paid' || empty($this->treasury_id) || (float) $this->net_total <= 0) {
            return null;
        }

        return new TreasuryPosting(
            treasuryId: (int) $this->treasury_id,
            type: TreasuryTransactionType::PayrollPayment,
            direction: TransactionDirection::Outflow,
            amount: (float) $this->net_total,
            title: "صرف مسير رواتب [{$this->title}] لعدد ({$this->items()->count()}) موظف",
            description: "إجمالي الأساسي: {$this->total_basic_salaries} | البدلات: {$this->total_allowances} | الخصومات: {$this->total_deductions} | أقساط السلف المخصومة: {$this->total_advance_deductions}",
            paymentReference: $this->reference_number,
        );
    }
}
