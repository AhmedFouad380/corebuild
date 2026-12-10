<?php

namespace App\Policies;

class ExpenseClaimPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_expenses';

    protected ?string $create = 'approve_expenses';

    protected ?string $update = 'approve_expenses';

    protected ?string $delete = 'approve_expenses';
}
