<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CraftsmanAssignmentPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_craftsman_assignments';

    protected ?string $create = 'manage_craftsman_assignments';

    protected ?string $update = 'manage_craftsman_assignments';

    protected ?string $delete = 'manage_craftsman_assignments';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
