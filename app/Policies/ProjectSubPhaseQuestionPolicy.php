<?php

namespace App\Policies;

class ProjectSubPhaseQuestionPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_phases';

    protected ?string $create = 'create_phases';

    protected ?string $update = 'edit_phases';

    protected ?string $delete = 'edit_phases';
}
