<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectActivityLogPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_audit_logs';

    protected ?string $create = null;

    protected ?string $update = null;

    protected ?string $delete = null;

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
