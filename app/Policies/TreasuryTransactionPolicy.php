<?php

namespace App\Policies;

class TreasuryTransactionPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_treasury_ledger';

    protected ?string $create = null;

    protected ?string $update = null;

    protected ?string $delete = null;
}
