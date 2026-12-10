<?php

namespace App\Policies;

class UserSalaryProfilePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_users';

    protected ?string $create = 'manage_users';

    protected ?string $update = 'manage_users';

    protected ?string $delete = 'manage_users';
}
