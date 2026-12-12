<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;

/** The phase cards (each with its sub-phases and craftsmen), then the phases table. */
class ProjectPhases extends ProjectSectionPage
{
    protected static string $section = 'phases';

    protected static array $headerActionNames = ['start_execution'];

    protected function getHeaderWidgets(): array
    {
        return [ProjectPhasesCardsWidget::make(['showSummary' => false])];
    }
}
