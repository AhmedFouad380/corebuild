<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PayrollItemPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_payroll';

    protected ?string $create = 'generate_payroll';

    protected ?string $update = 'generate_payroll';

    protected ?string $delete = 'generate_payroll';

    // Lines of a paid payroll are closed.
    public function update(User $user, Model $record): bool
    {
        return $record->payroll?->status !== 'paid' && parent::update($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $record->payroll?->status !== 'paid' && parent::delete($user, $record);
    }
}
