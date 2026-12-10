<?php

namespace App\Policies;

class ExpenseCategoryPolicy extends PermissionPolicy
{
    protected ?string $view = 'manage_categories';

    protected ?string $create = 'manage_categories';

    protected ?string $update = 'manage_categories';

    protected ?string $delete = 'manage_categories';
}
