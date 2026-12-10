<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Material requests: seen by whoever creates, approves or orders them, on projects they can
 * see. Submitting, approving and cancelling are checked again in MaterialSupplyService.
 */
class MaterialRequestPolicy extends PermissionPolicy
{
    protected ?string $create = 'create_material_requests';

    protected ?string $update = 'create_material_requests';

    protected ?string $delete = 'create_material_requests';

    public function viewAny(User $user): bool
    {
        return $user->canAny(['create_material_requests', 'approve_material_requests', 'manage_purchase_orders']);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user) && $this->inScope($user, $record);
    }

    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
