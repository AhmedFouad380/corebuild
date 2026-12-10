<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UserPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_users';

    protected ?string $create = 'manage_users';

    protected ?string $update = 'manage_users';

    protected ?string $delete = 'manage_users';

    // Nobody deletes their own account from the panel.
    public function delete(User $user, Model $record): bool
    {
        return ! $user->is($record) && parent::delete($user, $record);
    }
}
