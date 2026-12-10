<?php

namespace App\Policies;

class SupplierPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_suppliers';

    protected ?string $create = 'manage_suppliers';

    protected ?string $update = 'manage_suppliers';

    protected ?string $delete = 'manage_suppliers';
}
