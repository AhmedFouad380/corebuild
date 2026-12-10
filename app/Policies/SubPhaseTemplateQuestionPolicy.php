<?php

namespace App\Policies;

class SubPhaseTemplateQuestionPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_templates';

    protected ?string $create = 'manage_templates';

    protected ?string $update = 'manage_templates';

    protected ?string $delete = 'manage_templates';
}
