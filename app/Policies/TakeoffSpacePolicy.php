<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The takeoff form feeds the project's items, so it follows the same permissions.
 */
class TakeoffSpacePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_project_items';

    protected ?string $create = 'manage_project_items';

    protected ?string $update = 'manage_project_items';

    protected ?string $delete = 'manage_project_items';

    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
