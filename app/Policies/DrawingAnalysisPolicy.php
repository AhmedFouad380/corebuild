<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Every analysis is a paid call to the Claude API, so only users trusted with that spend run
 * or see them. Importing the result into the takeoff also needs manage_project_items.
 */
class DrawingAnalysisPolicy extends PermissionPolicy
{
    protected ?string $view = 'run_drawing_analysis';

    protected ?string $create = 'run_drawing_analysis';

    protected ?string $update = 'run_drawing_analysis';

    protected ?string $delete = 'run_drawing_analysis';

    protected function inScope(User $user, Model $record): bool
    {
        return $user->canAccessProject($record->project_id);
    }
}
