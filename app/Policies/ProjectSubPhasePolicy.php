<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectSubPhasePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_phases';

    protected ?string $create = 'create_phases';

    protected ?string $update = 'edit_phases';

    protected ?string $delete = 'edit_phases';

    // Only projects the user can see, and, for workers, only their own sub-phases.
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->phase?->project_id) && $record->isVisibleTo($user);
    }
}
