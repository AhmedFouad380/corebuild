<?php

namespace App\Policies;

class CompanyExpenseCategoryPolicy extends PermissionPolicy
{
    protected ?string $view = 'manage_company_expense_categories';

    protected ?string $create = 'manage_company_expense_categories';

    protected ?string $update = 'manage_company_expense_categories';

    protected ?string $delete = 'manage_company_expense_categories';
}
