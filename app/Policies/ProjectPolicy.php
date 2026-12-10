<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_projects';

    protected ?string $create = 'create_projects';

    protected ?string $update = 'edit_projects';

    protected ?string $delete = 'delete_projects';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record);
    }
}
