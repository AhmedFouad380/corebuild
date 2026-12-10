<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseClaimItem extends Model
{
    protected $fillable = [
        'expense_claim_id',
        'project_expense_id',
        'billed_amount',
        'billed_fee',
    ];

    protected $casts = [
        'billed_amount' => 'decimal:2',
        'billed_fee' => 'decimal:2',
    ];

    public function claim()
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function expense()
    {
        return $this->belongsTo(ProjectExpense::class, 'project_expense_id');
    }
}
