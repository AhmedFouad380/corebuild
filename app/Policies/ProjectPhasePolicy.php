<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectPhasePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_phases';

    protected ?string $create = 'create_phases';

    protected ?string $update = 'edit_phases';

    protected ?string $delete = 'edit_phases';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id) && $record->isVisibleTo($user);
    }
}
