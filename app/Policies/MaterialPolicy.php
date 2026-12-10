<?php

namespace App\Policies;

class MaterialPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_materials';

    protected ?string $create = 'manage_materials';

    protected ?string $update = 'manage_materials';

    protected ?string $delete = 'manage_materials';
}
