<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectItemPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_project_items';

    protected ?string $create = 'manage_project_items';

    protected ?string $update = 'manage_project_items';

    protected ?string $delete = 'manage_project_items';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
