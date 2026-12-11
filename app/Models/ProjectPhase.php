<?php

namespace App\Models;

use App\Traits\LogsProjectActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectPhase extends Model
{
    use SoftDeletes, LogsProjectActivity;

    protected $fillable = [
        'project_id',
        'supervisor_id',
        'name',
        'description',
        'weight',
        'progress_percentage',
        'order_index',
        'is_sequential',
        'source',
        'section',
        'start_date',
        'end_date',
        'status',
    ];

    protected $casts = [
        'is_sequential' => 'boolean',
        'weight' => 'decimal:2',
        'progress_percentage' => 'decimal:2',
        'order_index' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    /**
     * Phases a user may see: all of them with view_all_subphases, otherwise only phases they
     * supervise or that contain a sub-phase assigned to them.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null || $user->can('view_all_subphases')) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user) {
            $query->where($this->qualifyColumn('supervisor_id'), $user->id)
                ->orWhereHas('subPhases', fn (Builder $subPhases) => $subPhases->where('assigned_to', $user->id));
        });
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->can('view_all_subphases')
            || (int) $this->supervisor_id === $user->id
            || $this->subPhases()->where('assigned_to', $user->id)->exists();
    }

    public function craftsmanAssignments()
    {
        return $this->hasMany(CraftsmanAssignment::class, 'project_phase_id')->orderBy('start_date');
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function subPhases()
    {
        return $this->hasMany(ProjectSubPhase::class)->orderBy('order_index');
    }

    public function expenses()
    {
        return $this->hasMany(ProjectExpense::class);
    }

    /**
     * Recalculate phase progress from sub-phases
     */
    public function recalculateProgress(): void
    {
        $subPhases = $this->subPhases()->get();
        $totalPhaseProgress = 0.00;

        foreach ($subPhases as $subPhase) {
            if ($subPhase->status === 'approved' || $subPhase->is_completed) {
                $totalPhaseProgress += (float) $subPhase->weight;
            }
        }

        $this->progress_percentage = min(100.00, round($totalPhaseProgress, 2));
        
        if ($this->progress_percentage >= 100.00) {
            $this->status = 'completed';
        } elseif ($this->progress_percentage > 0) {
            $this->status = 'in_progress';
        }

        $this->saveQuietly();

        // Trigger project progress update
        $this->project->recalculateProgress();
    }
}
