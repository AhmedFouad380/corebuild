<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PayrollPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_payroll';

    protected ?string $create = 'generate_payroll';

    protected ?string $update = 'generate_payroll';

    protected ?string $delete = 'generate_payroll';

    // A paid payroll is closed.
    public function update(User $user, Model $record): bool
    {
        return $record->status !== 'paid' && parent::update($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $record->status !== 'paid' && parent::delete($user, $record);
    }
}
