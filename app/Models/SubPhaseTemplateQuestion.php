<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubPhaseTemplateQuestion extends Model
{
    protected $fillable = [
        'sub_phase_template_id',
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

    public function subPhaseTemplate()
    {
        return $this->belongsTo(SubPhaseTemplate::class, 'sub_phase_template_id');
    }
}
