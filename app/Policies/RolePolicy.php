<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RolePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_roles';

    protected ?string $create = 'manage_roles';

    protected ?string $update = 'manage_roles';

    protected ?string $delete = 'manage_roles';

    // The admin role always holds every permission (see RolesAndPermissionsSeeder).
    public function update(User $user, Model $record): bool
    {
        return $record->name !== 'admin' && parent::update($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $record->name !== 'admin' && parent::delete($user, $record);
    }
}
