<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ContractPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_contracts';

    protected ?string $create = 'manage_contracts';

    protected ?string $update = 'manage_contracts';

    protected ?string $delete = 'manage_contracts';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->can('view_all_projects') || $record->projects()->visibleTo($user)->exists();
    }
}
