<?php

namespace App\Filament\Client\Resources\ProjectResource\Pages;

use App\Filament\Client\Resources\ProjectResource;
use App\Filament\Client\Resources\ProjectResource\Widgets\ProjectPhasesWidget;
use Filament\Resources\Pages\ViewRecord;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProjectPhasesWidget::class,
        ];
    }
}
