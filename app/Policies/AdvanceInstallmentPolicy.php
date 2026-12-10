<?php

namespace App\Policies;

class AdvanceInstallmentPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_advances';

    protected ?string $create = 'manage_advances';

    protected ?string $update = 'manage_advances';

    protected ?string $delete = 'manage_advances';
}
