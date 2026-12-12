<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Someone on the company payroll. Separate from User: most employees never log in; when one
 * does, user_id links the two.
 */
class Employee extends Model
{
    use SoftDeletes;

    public const PAYMENT_METHODS = [
        'cash' => 'كاش',
        'bank_transfer' => 'تحويل بنكي',
        'e_wallet' => 'محفظة إلكترونية',
        'cheque' => 'شيك',
    ];

    protected $fillable = [
        'code', 'name', 'phone', 'national_id', 'job_title', 'department', 'hire_date', 'end_date',
        'basic_salary', 'allowances', 'fixed_deductions', 'payment_method', 'bank_name', 'account_number',
        'user_id', 'is_active', 'notes',
    ];

    protected $casts = [
        'hire_date' => 'date',
        'end_date' => 'date',
        'basic_salary' => 'decimal:2',
        'allowances' => 'decimal:2',
        'fixed_deductions' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Employee $employee) {
            $employee->code ??= 'TMP-'.Str::random(20);
        });

        // The code comes from the id, so two employees added at once can't collide.
        static::created(function (Employee $employee) {
            if (str_starts_with($employee->code, 'TMP-')) {
                $employee->code = sprintf('EMP-%04d', $employee->id);
                $employee->saveQuietly();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(EmployeeAdvance::class);
    }

    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    /** Basic salary plus allowances: what the month pays before any deduction. */
    public function grossSalary(): float
    {
        return round((float) $this->basic_salary + (float) $this->allowances, 2);
    }

    /** Gross minus the fixed monthly deductions (insurance, tax). */
    public function fixedNetSalary(): float
    {
        return round(max(0, $this->grossSalary() - (float) $this->fixed_deductions), 2);
    }

    /** What is still owed on advances that were paid out. */
    public function advancesBalance(): float
    {
        return round((float) $this->advances()->whereIn('status', ['disbursed'])->sum('remaining_amount'), 2);
    }

    /** Active employees who were on staff at some point of the given month. */
    public function scopePayableIn(Builder $query, CarbonInterface $month): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $month->copy()->endOfMonth()))
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $month->copy()->startOfMonth()));
    }
}
