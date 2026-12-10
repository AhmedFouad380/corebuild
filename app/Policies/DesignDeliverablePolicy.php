<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Design deliverables: seen with the project's phases (clients included), uploaded and sent
 * with manage_design_deliverables. The client's own decision is checked in
 * DesignDeliverableService::decide (the project's client, or staff on their behalf).
 */
class DesignDeliverablePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_phases';

    protected ?string $create = 'manage_design_deliverables';

    protected ?string $update = 'manage_design_deliverables';

    protected ?string $delete = 'manage_design_deliverables';

    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
