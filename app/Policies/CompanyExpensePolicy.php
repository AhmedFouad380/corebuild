<?php

namespace App\Policies;

class CompanyExpensePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_company_expenses';

    protected ?string $create = 'create_company_expenses';

    protected ?string $update = 'edit_company_expenses';

    protected ?string $delete = 'delete_company_expenses';
}
