<?php

namespace App\Filament\Resources\ProjectResource\Widgets;

use App\Models\Project;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;

class ProjectPhasesCardsWidget extends Widget
{
    protected static string $view = 'filament.resources.projects.phases-cards-widget';

    protected int|string|array $columnSpan = 'full';

    public ?Model $record = null;

    /** The KPI header above the cards; the new overview page shows it on its own. */
    public bool $showSummary = true;

    public function getProject(): ?Project
    {
        if ($this->record instanceof Project) {
            $user = auth()->user();

            // Workers only see their own phases and sub-phases.
            $relations = [
                'phases' => fn ($query) => $query->visibleTo($user),
                'phases.subPhases' => fn ($query) => $query->visibleTo($user),
                'phases.subPhases.questions',
                'phases.supervisor',
                'client',
                'contract',
                'projectManager',
                'approvedEstimate',
            ];

            if ($user?->can('view_craftsman_assignments')) {
                $relations['phases.craftsmanAssignments'] = fn ($query) => $query->with('craftsman');
                $relations['craftsmanAssignments'] = fn ($query) => $query->with('craftsman');
            }

            return $this->record->load($relations);
        }

        return null;
    }
}
