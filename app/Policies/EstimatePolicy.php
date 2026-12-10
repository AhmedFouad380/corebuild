<?php

namespace App\Policies;

use App\Enums\EstimateStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Estimates are issued from a project and never edited or deleted (a newer version replaces
 * them). Clients only see the versions sent to them.
 */
class EstimatePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_estimates';

    protected ?string $create = 'create_estimates';

    protected ?string $update = null;

    protected ?string $delete = null;

    protected function inScope(User $user, Model $record): bool
    {
        if (! $user->canAccessProject($record->project_id)) {
            return false;
        }

        return ! $user->hasRole('client') || in_array($record->status, EstimateStatus::clientVisible(), true);
    }
}
