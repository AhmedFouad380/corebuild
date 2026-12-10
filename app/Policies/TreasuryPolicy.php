<?php

namespace App\Policies;

class TreasuryPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_treasuries';

    protected ?string $create = 'manage_treasuries';

    protected ?string $update = 'manage_treasuries';

    protected ?string $delete = 'manage_treasuries';
}
