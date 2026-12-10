<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Stage payments: seen by whoever sees the project's payments (clients included), managed
 * with manage_payment_milestones. Opening a stage before its payment is a separate
 * permission (override_stage_payment), checked on the action.
 */
class ProjectPaymentMilestonePolicy extends PermissionPolicy
{
    protected ?string $view = 'view_payments';

    protected ?string $create = 'manage_payment_milestones';

    protected ?string $update = 'manage_payment_milestones';

    protected ?string $delete = 'manage_payment_milestones';

    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
