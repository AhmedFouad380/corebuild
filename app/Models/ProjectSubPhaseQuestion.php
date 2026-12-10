<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectSubPhaseQuestion extends Model
{
    protected $fillable = [
        'project_sub_phase_id',
        'question_text',
        'question_type',
        'options',
        'requires_attachment',
        'attachment_instructions',
        'is_required',
        'order_index',
    ];

    protected $casts = [
        'options' => 'array',
        'requires_attachment' => 'boolean',
        'is_required' => 'boolean',
        'order_index' => 'integer',
    ];

    public function subPhase()
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function answers()
    {
        return $this->hasMany(ProjectSubPhaseAnswer::class);
    }
}
