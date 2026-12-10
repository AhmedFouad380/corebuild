<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSalaryProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'job_title',
        'department',
        'hire_date',
        'basic_salary',
        'housing_allowance',
        'transportation_allowance',
        'other_allowances',
        'fixed_deductions',
        'payment_type',
        'bank_name',
        'account_number',
        'iban',
        'is_active',
    ];

    protected $casts = [
        'hire_date' => 'date',
        'basic_salary' => 'decimal:2',
        'housing_allowance' => 'decimal:2',
        'transportation_allowance' => 'decimal:2',
        'other_allowances' => 'decimal:2',
        'fixed_deductions' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTotalGrossSalaryAttribute(): float
    {
        return (float) ($this->basic_salary + $this->housing_allowance + $this->transportation_allowance + $this->other_allowances);
    }

    public function getEstimatedNetSalaryAttribute(): float
    {
        return max(0, $this->total_gross_salary - (float) $this->fixed_deductions);
    }
}
