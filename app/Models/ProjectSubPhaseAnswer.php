<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectSubPhaseAnswer extends Model
{
    protected $fillable = [
        'sub_phase_submission_id',
        'project_sub_phase_question_id',
        'answer_value',
        'attachment_path',
        'attachment_name',
        'attachment_type',
        'notes',
    ];

    public function submission()
    {
        return $this->belongsTo(SubPhaseSubmission::class, 'sub_phase_submission_id');
    }

    public function question()
    {
        return $this->belongsTo(ProjectSubPhaseQuestion::class, 'project_sub_phase_question_id');
    }
}
