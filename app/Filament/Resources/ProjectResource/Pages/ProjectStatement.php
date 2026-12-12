<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ClientResource;
use App\Filament\Resources\ProjectResource;
use App\Models\Project;
use App\Services\Statements\StatementDocument;
use Carbon\CarbonImmutable;
use Filament\Actions;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Url;

/** كشف حساب المشروع: every pound in and out of the project, with a running balance. */
class ProjectStatement extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ProjectResource::class;

    protected static string $view = 'filament.statements.project-statement';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::canView($this->getRecord()), 403);
    }

    public static function canView(Project $project): bool
    {
        $user = auth()->user();

        return StatementDocument::canViewStatements($user) && $user->canAccessProject($project);
    }

    public function getTitle(): string
    {
        return 'كشف حساب المشروع: '.$this->getRecord()->name;
    }

    public function getBreadcrumbs(): array
    {
        return [
            ProjectResource::getUrl() => 'المشاريع',
            ProjectResource::getUrl('view', ['record' => $this->getRecord()]) => $this->getRecord()->name,
            'كشف الحساب',
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('print')->label('طباعة / PDF')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('statements.project', array_filter(['project' => $this->getRecord(), 'from' => $this->from, 'to' => $this->to, 'autoprint' => 1])), shouldOpenInNewTab: true),
            Actions\Action::make('excel')->label('تصدير Excel')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(fn () => route('statements.project', array_filter(['project' => $this->getRecord(), 'from' => $this->from, 'to' => $this->to, 'format' => 'xlsx']))),
            Actions\Action::make('client_statement')->label('كشف حساب العميل')->icon('heroicon-o-user')->color('gray')
                ->url(fn () => ClientResource::getUrl('statement', ['record' => $this->getRecord()->client_id]))
                ->visible(fn () => $this->getRecord()->client_id !== null),
        ];
    }

    protected function getViewData(): array
    {
        /** @var Project $project */
        $project = $this->getRecord();

        $document = StatementDocument::project($project->loadMissing('client'), $this->date($this->from), $this->date($this->to));

        return [
            'document' => $document,
            'statement' => $document->statement,
            'project' => $project,
        ];
    }

    private function date(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value)->startOfDay() : null;
    }
}
