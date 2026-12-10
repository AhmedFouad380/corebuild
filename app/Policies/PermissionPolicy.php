<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Maps Filament / Laravel policy abilities to the permissions defined in
 * RolesAndPermissionsSeeder.
 *
 * Every ability Filament may ask for is implemented here. Filament allows an ability whose
 * method is missing from the policy, so leaving one out would silently open it.
 * A null permission means nobody may do it (e.g. editing a posted treasury transaction).
 */
abstract class PermissionPolicy
{
    protected ?string $view = null;

    protected ?string $create = null;

    protected ?string $update = null;

    protected ?string $delete = null;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, $this->view);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->allows($user, $this->view) && $this->inScope($user, $record);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, $this->create);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->allows($user, $this->update) && $this->inScope($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->allows($user, $this->delete) && $this->inScope($user, $record);
    }

    public function deleteAny(User $user): bool
    {
        return $this->allows($user, $this->delete);
    }

    public function restore(User $user, Model $record): bool
    {
        return $this->allows($user, $this->delete) && $this->inScope($user, $record);
    }

    public function restoreAny(User $user): bool
    {
        return $this->allows($user, $this->delete);
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Model $record): bool
    {
        return $this->allows($user, $this->create);
    }

    public function reorder(User $user): bool
    {
        return $this->allows($user, $this->update);
    }

    // Relation-manager abilities (attach/detach/associate/dissociate) follow update rights.
    public function attach(User $user, ...$args): bool
    {
        return $this->allows($user, $this->update);
    }

    public function attachAny(User $user): bool
    {
        return $this->allows($user, $this->update);
    }

    public function detach(User $user, ...$args): bool
    {
        return $this->allows($user, $this->update);
    }

    public function detachAny(User $user): bool
    {
        return $this->allows($user, $this->update);
    }

    public function associate(User $user, ...$args): bool
    {
        return $this->allows($user, $this->update);
    }

    public function associateAny(User $user): bool
    {
        return $this->allows($user, $this->update);
    }

    public function dissociate(User $user, ...$args): bool
    {
        return $this->allows($user, $this->update);
    }

    public function dissociateAny(User $user): bool
    {
        return $this->allows($user, $this->update);
    }

    /**
     * Record-level rule on top of the permission (e.g. "only projects assigned to me").
     * Lists are filtered separately, in each resource's getEloquentQuery().
     */
    protected function inScope(User $user, Model $record): bool
    {
        return true;
    }

    protected function allows(User $user, ?string $permission): bool
    {
        return $permission !== null && $user->can($permission);
    }
}
