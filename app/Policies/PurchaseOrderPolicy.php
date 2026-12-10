<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Purchase orders: managed with manage_purchase_orders; seen also by the site (to record
 * deliveries) and by whoever approves requests.
 */
class PurchaseOrderPolicy extends PermissionPolicy
{
    protected ?string $create = 'manage_purchase_orders';

    protected ?string $update = 'manage_purchase_orders';

    protected ?string $delete = 'manage_purchase_orders';

    public function viewAny(User $user): bool
    {
        return $user->canAny(['manage_purchase_orders', 'receive_purchase_orders', 'approve_material_requests']);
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
