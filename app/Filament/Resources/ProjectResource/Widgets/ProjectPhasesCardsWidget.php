<?php

namespace App\Filament\Resources\ProjectResource\Widgets;

use App\Models\Project;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;

class ProjectPhasesCardsWidget extends Widget
{
    protected static string $view = 'filament.resources.projects.phases-cards-widget';
    protected int | string | array $columnSpan = 'full';

    public ?Model $record = null;

    public function getProject(): ?Project
    {
        if ($this->record instanceof Project) {
            $user = auth()->user();

            // Workers only see their own phases and sub-phases.
            return $this->record->load([
                'phases' => fn ($query) => $query->visibleTo($user),
                'phases.subPhases' => fn ($query) => $query->visibleTo($user),
                'phases.subPhases.questions',
                'phases.supervisor',
                'client',
            ]);
        }
        return null;
    }
}
