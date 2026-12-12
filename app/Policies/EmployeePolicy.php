<?php

namespace App\Policies;

/** Employees are kept by whoever runs the payroll. */
class EmployeePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_payroll';

    protected ?string $create = 'generate_payroll';

    protected ?string $update = 'generate_payroll';

    protected ?string $delete = 'generate_payroll';
}
