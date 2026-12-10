<?php

namespace App\Policies;

class WorkItemPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_work_items';

    protected ?string $create = 'manage_work_items';

    protected ?string $update = 'manage_work_items';

    protected ?string $delete = 'manage_work_items';
}
