<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\GuardsStatusPermissions;
use App\Models\Concerns\PostsToTreasury;
use App\Services\PayrollService;
use App\Support\TreasuryPosting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Payroll extends Model
{
    use GuardsStatusPermissions, HasFactory, PostsToTreasury, SoftDeletes;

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
                $payroll->reference_number = 'PAY-'.sprintf('%04d%02d', $payroll->year, $payroll->month);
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

        // A deleted payroll of the same month (already emptied) would block the month's
        // unique keys; it goes for good when the month is made again.
        static::creating(function ($payroll) {
            static::onlyTrashed()->where('month', $payroll->month)->where('year', $payroll->year)->get()->each->forceDelete();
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

            // Frees its advance installments for the next payroll.
            $payroll->items()->get()->each->delete();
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
     * Adds every employee on staff this month and works out each line: the employee's salary,
     * and the advance installments due by the end of the month (see PayrollService::sync).
     */
    public function generateForEmployees(): void
    {
        app(PayrollService::class)->sync($this);
    }

    /** The first day of the payroll's month. */
    public function period(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->month, 1);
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
            // Installments may have been paid in cash or rescheduled since the lines were worked
            // out: each line's deduction is checked again, keeping its typed bonuses and penalties.
            $service = app(PayrollService::class);
            foreach ($this->items()->with(['employee', 'payroll'])->get() as $item) {
                $service->syncItem($item);
            }
            $this->unsetRelation('items');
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
                $installments = AdvanceInstallment::where('payroll_item_id', $item->id)->where('status', 'pending')->get();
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
