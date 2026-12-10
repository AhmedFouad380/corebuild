<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubPhaseSubmission extends Model
{
    protected $fillable = [
        'project_sub_phase_id',
        'submitted_by',
        'notes',
        'latitude',
        'longitude',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
    ];

    public function subPhase()
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function answers()
    {
        return $this->hasMany(ProjectSubPhaseAnswer::class);
    }

    public function attachments()
    {
        return $this->hasMany(SubmissionAttachment::class);
    }
}
