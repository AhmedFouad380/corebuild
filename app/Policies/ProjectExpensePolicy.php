<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ProjectExpensePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_expenses';

    protected ?string $create = 'create_expenses';

    protected ?string $update = 'edit_expenses';

    protected ?string $delete = 'delete_expenses';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
