<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubPhaseTemplate extends Model
{
    protected $fillable = [
        'phase_template_id',
        'name',
        'description',
        'default_weight',
        'duration_days',
        'action_type',
        'order_index',
        'requires_client_approval',
        'free_revisions',
        'per_space',
        'completes_on',
    ];

    protected $casts = [
        'default_weight' => 'decimal:2',
        'order_index' => 'integer',
        'requires_client_approval' => 'boolean',
        'free_revisions' => 'integer',
        'per_space' => 'boolean',
        'duration_days' => 'integer',
    ];

    public function phaseTemplate()
    {
        return $this->belongsTo(PhaseTemplate::class, 'phase_template_id');
    }

    public function workItems()
    {
        return $this->hasMany(WorkItem::class);
    }

    public function questions()
    {
        return $this->hasMany(SubPhaseTemplateQuestion::class)->orderBy('order_index');
    }
}
