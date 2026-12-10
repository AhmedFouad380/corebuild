<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contract extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'client_id',
        'contract_number',
        'title',
        'pricing_model',
        'total_amount',
        'management_fee_percentage',
        'initial_deposit',
        'start_date',
        'end_date',
        'status',
        'terms_and_conditions',
        'contract_file_path',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'management_fee_percentage' => 'decimal:2',
        'initial_deposit' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function projects()
    {
        return $this->hasMany(Project::class);
    }

    public function payments()
    {
        return $this->hasMany(ClientPayment::class);
    }
}
