<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ClientPaymentPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_payments';

    protected ?string $create = 'create_payments';

    protected ?string $update = 'edit_payments';

    protected ?string $delete = 'delete_payments';

    // Only projects the user can see (Project::scopeVisibleTo).
    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
