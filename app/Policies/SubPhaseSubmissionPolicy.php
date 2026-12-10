<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SubPhaseSubmissionPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_phases';

    protected ?string $create = 'submit_subphases';

    protected ?string $update = 'approve_subphases';

    protected ?string $delete = 'approve_subphases';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->subPhase?->phase?->project_id)
            && (bool) $record->subPhase?->isVisibleTo($user);
    }
}
