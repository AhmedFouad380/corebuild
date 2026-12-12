<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Support\ProjectSections;
use Filament\Actions\Action;
use Illuminate\Contracts\Support\Htmlable;

/**
 * One section of the project (design, takeoff, execution...) on its own page, reached from the
 * project's side menu. It shows that section's tabs only. The old page (ViewProject) is unchanged.
 */
abstract class ProjectSectionPage extends ViewProject
{
    protected static string $view = 'filament.resources.projects.project-section';

    /** Key in ProjectSections::all(). */
    protected static string $section;

    /** @var list<string> header actions of the old page that belong to this section */
    protected static array $headerActionNames = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);

        abort_unless(ProjectSections::isVisible($this->getRecord(), static::$section), 403);
    }

    public static function sectionKey(): string
    {
        return static::$section;
    }

    public function getRelationManagers(): array
    {
        return ProjectSections::visibleManagers($this->getRecord())[static::$section] ?? [];
    }

    protected function getHeaderActions(): array
    {
        return array_values(array_filter(
            parent::getHeaderActions(),
            fn ($action): bool => $action instanceof Action && in_array($action->getName(), static::$headerActionNames, true),
        ));
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }

    public function getTitle(): string|Htmlable
    {
        return ProjectSections::all()[static::$section]['label'];
    }

    public function getSubheading(): ?string
    {
        return $this->getRecord()->name.' · '.$this->getRecord()->project_code;
    }

    public function getBreadcrumbs(): array
    {
        $record = $this->getRecord();

        return [
            ProjectResource::getUrl() => ProjectResource::getBreadcrumb(),
            ProjectResource::getUrl('view', ['record' => $record]) => $record->name,
            ProjectSections::all()[static::$section]['label'],
        ];
    }
}
