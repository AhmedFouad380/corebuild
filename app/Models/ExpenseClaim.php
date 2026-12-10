<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenseClaim extends Model
{
    protected $fillable = [
        'project_id',
        'client_id',
        'claim_number',
        'title',
        'from_date',
        'to_date',
        'subtotal_expenses',
        'total_management_fee',
        'grand_total',
        'deducted_from_advance',
        'remaining_payable',
        'status',
        'pdf_summary_path',
    ];

    protected $casts = [
        'from_date' => 'date',
        'to_date' => 'date',
        'subtotal_expenses' => 'decimal:2',
        'total_management_fee' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'deducted_from_advance' => 'decimal:2',
        'remaining_payable' => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function items()
    {
        return $this->hasMany(ExpenseClaimItem::class);
    }
}
