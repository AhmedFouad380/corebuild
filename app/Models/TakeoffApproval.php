<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TakeoffApproval extends Model
{
    protected $fillable = ['project_id', 'role', 'approved_by', 'approved_at'];

    protected $casts = ['approved_at' => 'datetime'];

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
