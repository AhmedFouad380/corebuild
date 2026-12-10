<?php

namespace App\Filament\Pages;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

class ProjectProgressReportPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-chart-pie';
    protected static ?string $navigationLabel = 'تقارير ومعدلات نسب الإنجاز';
    protected static ?string $title = 'تقارير ومصفوفة نسب إنجاز المشاريع والمراحل';
    protected static ?string $navigationGroup = 'التقارير والإحصائيات';
    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.project-progress-report-page';

    public ?string $status = null;
    public ?int $client_id = null;
    public ?int $project_manager_id = null;
    public ?string $project_type = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('view_projects')
            && (bool) auth()->user()?->canSeeProjectProgress();
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Grid::make(4)
                    ->schema([
                        Select::make('status')
                            ->label('حالة المشروع')
                            ->options([
                                'in_progress' => 'قيد التنفيذ',
                                'planned' => 'مخطط / لم يبدأ',
                                'on_hold' => 'معلق / متوقف مؤقتاً',
                                'completed' => 'مكتمل ومسلم',
                            ])
                            ->placeholder('جميع الحالات')
                            ->reactive(),

                        Select::make('client_id')
                            ->label('العميل')
                            ->options(fn () => Client::whereIn('id', Project::visibleTo(auth()->user())->select('client_id'))->pluck('name', 'id'))
                            ->placeholder('جميع العملاء')
                            ->searchable()
                            ->reactive(),

                        Select::make('project_manager_id')
                            ->label('مدير المشروع / المهندس')
                            ->options(User::pluck('name', 'id'))
                            ->placeholder('جميع المدراء')
                            ->searchable()
                            ->reactive(),

                        Select::make('project_type')
                            ->label('نوع المشروع')
                            ->options([
                                'finishing' => 'تشطيب وديكور',
                                'construction' => 'بناء ومقاولات عامة',
                                'renovation' => 'ترميم وتجديد',
                                'commercial' => 'تجاري وإداري',
                            ])
                            ->placeholder('جميع الأنواع')
                            ->reactive(),
                    ]),
            ]);
    }

    public function resetFilters(): void
    {
        $this->status = null;
        $this->client_id = null;
        $this->project_manager_id = null;
        $this->project_type = null;
        $this->form->fill();
    }

    public function getProjects()
    {
        return Project::query()
            ->visibleTo(auth()->user())
            ->with([
                'client',
                'projectManager',
                'phases' => fn ($query) => $query->visibleTo(auth()->user()),
                'phases.subPhases' => fn ($query) => $query->visibleTo(auth()->user()),
            ])
            ->when($this->status, fn ($q, $s) => $q->where('status', $s))
            ->when($this->client_id, fn ($q, $id) => $q->where('client_id', $id))
            ->when($this->project_manager_id, fn ($q, $id) => $q->where('project_manager_id', $id))
            ->when($this->project_type, fn ($q, $t) => $q->where('project_type', $t))
            ->orderByDesc('progress_percentage')
            ->get();
    }

    public function getProgressStats(): array
    {
        $projects = $this->getProjects();
        $totalProjects = $projects->count();
        $avgProgress = $totalProjects > 0 ? $projects->avg('progress_percentage') : 0;

        $completedProjects = $projects->where('status', 'completed')->count();
        $inProgressProjects = $projects->where('status', 'in_progress')->count();

        $delayedProjects = $projects->filter(function ($p) {
            return $p->expected_end_date && $p->expected_end_date->isPast() && $p->status !== 'completed';
        })->count();

        $totalPhases = 0;
        $completedPhases = 0;
        $totalSubPhases = 0;
        $approvedSubPhases = 0;

        foreach ($projects as $p) {
            foreach ($p->phases as $ph) {
                $totalPhases++;
                if ($ph->progress_percentage >= 100) {
                    $completedPhases++;
                }
                foreach ($ph->subPhases as $sp) {
                    $totalSubPhases++;
                    if ($sp->status === 'approved') {
                        $approvedSubPhases++;
                    }
                }
            }
        }

        return [
            'total_projects' => $totalProjects,
            'avg_progress' => round($avgProgress, 1),
            'in_progress' => $inProgressProjects,
            'completed' => $completedProjects,
            'delayed' => $delayedProjects,
            'total_phases' => $totalPhases,
            'completed_phases' => $completedPhases,
            'total_sub_phases' => $totalSubPhases,
            'approved_sub_phases' => $approvedSubPhases,
        ];
    }
}
