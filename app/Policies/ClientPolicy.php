<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ClientPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_clients';

    protected ?string $create = 'manage_clients';

    protected ?string $update = 'manage_clients';

    protected ?string $delete = 'manage_clients';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->can('view_all_projects') || $record->projects()->visibleTo($user)->exists();
    }
}
