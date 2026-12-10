<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Widgets\ProjectPhasesCardsWidget;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()
                ->label('تعديل بيانات المشروع')
                ->icon('heroicon-m-pencil-square')
                ->color('warning'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            ProjectPhasesCardsWidget::class,
        ];
    }

    public function getTitle(): string
    {
        return "متابعة مراحل: {$this->record->name}";
    }
}
