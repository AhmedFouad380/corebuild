<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Budget lines come from the approved estimate (ProjectBudgetService); nobody edits them by
 * hand. Seeing them is seeing the project's money.
 */
class BudgetLinePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_project_financials';

    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
