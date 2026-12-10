<?php

namespace App\Policies;

class CraftsmanPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_craftsmen';

    protected ?string $create = 'manage_craftsmen';

    protected ?string $update = 'manage_craftsmen';

    protected ?string $delete = 'manage_craftsmen';
}
