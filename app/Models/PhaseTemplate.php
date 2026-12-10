<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhaseTemplate extends Model
{
    protected $fillable = [
        'project_template_id',
        'name',
        'description',
        'default_weight',
        'order_index',
        'is_sequential',
    ];

    protected $casts = [
        'default_weight' => 'decimal:2',
        'order_index' => 'integer',
        'is_sequential' => 'boolean',
    ];

    public function template()
    {
        return $this->belongsTo(ProjectTemplate::class, 'project_template_id');
    }

    public function subPhases()
    {
        return $this->hasMany(SubPhaseTemplate::class)->orderBy('order_index');
    }
}
