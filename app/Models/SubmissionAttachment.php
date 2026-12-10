<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubmissionAttachment extends Model
{
    protected $fillable = [
        'sub_phase_submission_id',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'photo_type',
        'caption',
    ];

    public function submission()
    {
        return $this->belongsTo(SubPhaseSubmission::class, 'sub_phase_submission_id');
    }
}
