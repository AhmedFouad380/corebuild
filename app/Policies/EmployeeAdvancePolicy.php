<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EmployeeAdvancePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_advances';

    protected ?string $create = 'create_advances';

    protected ?string $update = 'manage_advances';

    protected ?string $delete = 'manage_advances';

    public function delete(User $user, Model $record): bool
    {
        return ! $record->hasSettledInstallments() && parent::delete($user, $record);
    }
}
