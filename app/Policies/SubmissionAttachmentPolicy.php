<?php

namespace App\Policies;

class SubmissionAttachmentPolicy extends PermissionPolicy
{
    protected ?string $view = 'view_phases';

    protected ?string $create = 'submit_subphases';

    protected ?string $update = 'submit_subphases';

    protected ?string $delete = 'submit_subphases';
}
