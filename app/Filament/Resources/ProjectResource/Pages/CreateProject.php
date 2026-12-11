<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Services\ProjectCloneService;
use Filament\Resources\Pages\CreateRecord;

class CreateProject extends CreateRecord
{
    protected static string $resource = ProjectResource::class;

    // The form's template field promises the phases get cloned; do it once the project exists.
    protected function afterCreate(): void
    {
        $project = $this->record;

        // Design comes first in any project with design; its execution phases are built later
        // from the approved estimate.
        if (app(ProjectCloneService::class)->addDesignStages($project)) {
            return;
        }

        if ($project->template && $project->phases()->doesntExist() && auth()->user()?->can('clone_templates')) {
            app(ProjectCloneService::class)->cloneTemplateToProject($project, $project->template);
        }
    }
}
