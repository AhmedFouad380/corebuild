<?php

namespace App\Models;

use App\Enums\DeliverableStatus;
use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the client approves in a design stage: the 2D plan, the 3D of one space, the
 * execution drawings. It goes through versions; each version after the first is a revision.
 */
class DesignDeliverable extends Model
{
    use BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'project_sub_phase_id',
        'title',
        'status',
        'free_revisions',
        'revisions_used',
        'extra_revisions_approved',
        'staff_note',
        'sort_order',
    ];

    protected $casts = [
        'status' => DeliverableStatus::class,
        'free_revisions' => 'integer',
        'revisions_used' => 'integer',
        'extra_revisions_approved' => 'integer',
        'sort_order' => 'integer',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function subPhase()
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function versions()
    {
        return $this->hasMany(DesignDeliverableVersion::class)->orderBy('version_no');
    }

    public function latestVersion()
    {
        return $this->hasOne(DesignDeliverableVersion::class)->latestOfMany('version_no');
    }

    /** Revisions still allowed without a manager's approval; null when unlimited. */
    public function revisionsLeft(): ?int
    {
        if ($this->free_revisions === null) {
            return null;
        }

        return max(0, $this->free_revisions + $this->extra_revisions_approved - $this->revisions_used);
    }

    public function revisionsLabel(): string
    {
        if ($this->free_revisions === null) {
            return "{$this->revisions_used} تعديل";
        }

        $extra = $this->extra_revisions_approved ? " + {$this->extra_revisions_approved} زيادة" : '';

        return "{$this->revisions_used} من {$this->free_revisions}{$extra}";
    }

    /** The project's client, who decides from the portal. */
    public function isClientOf(?User $user): bool
    {
        return $user !== null && (int) $this->project?->client?->user_id === (int) $user->id;
    }
}
