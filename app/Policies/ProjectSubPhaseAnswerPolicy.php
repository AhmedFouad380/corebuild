<?php

namespace App\Policies;

class ProjectSubPhaseAnswerPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_phases';

    protected ?string $create = 'submit_subphases';

    protected ?string $update = 'submit_subphases';

    protected ?string $delete = 'submit_subphases';
}
