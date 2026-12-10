<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Estimate lines are a snapshot: only their risk % can be overridden, before sending.
 */
class EstimateItemPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_estimates';

    protected ?string $create = null;

    protected ?string $update = 'override_estimate_risk';

    protected ?string $delete = null;

    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->estimate?->project_id);
    }
}
