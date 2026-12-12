<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Enums\DeliverableStatus;
use App\Enums\MaterialRequestStatus;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Support\ProjectSections;
use App\Models\DesignDeliverable;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\ProjectActivityLog;
use App\Models\ProjectItem;
use App\Models\ProjectPaymentMilestone;
use App\Models\ProjectSubPhase;
use App\Models\PurchaseOrder;
use App\Models\TakeoffSpace;
use App\Services\CustodyForecast;
use App\Services\ProjectAlerts;
use Filament\Actions;
use Filament\Infolists\Infolist;
use Filament\Support\Enums\MaxWidth;

/**
 * The project's overview, the page a project opens on: headline numbers, what needs attention
 * now, and a card per section. Each section is its own page in the project's side menu
 * (ProjectSectionPage). The old page (ViewProject) is unchanged.
 */
class ViewProjectV2 extends ViewProject
{
    protected static string $view = 'filament.resources.projects.project-overview';

    /** @var list<array<string, mixed>>|null */
    protected ?array $alertsCache = null;

    public function getRelationManagers(): array
    {
        return [];
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        $old = collect(parent::getHeaderActions())->keyBy(fn (Actions\Action $action) => $action->getName());

        return array_values(array_filter([
            Actions\Action::make('details')
                ->label('بيانات المشروع والعقد')
                ->icon('heroicon-o-identification')
                ->color('gray')
                ->slideOver()
                ->modalWidth(MaxWidth::FourExtraLarge)
                ->modalHeading(fn () => $this->getRecord()->name)
                ->record(fn () => $this->getRecord())
                ->infolist(fn (Infolist $infolist) => ProjectResource::infolist($infolist))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('إغلاق'),
            $old->get('statement'),
            $old->get('start_execution'),
            $old->get('edit'),
            Actions\ActionGroup::make(array_values(array_filter([
                $old->get('initial_schedule'),
                $old->get('print_estimate'),
                $old->get('open_map'),
            ])))
                ->label('المزيد')
                ->icon('heroicon-m-ellipsis-vertical')
                ->color('gray')
                ->button(),
        ]));
    }

    /** The project with what the KPI header reads, workers seeing only their own phases. */
    public function overviewProject(): Project
    {
        $user = auth()->user();
        $relations = [
            'phases' => fn ($query) => $query->visibleTo($user),
            'phases.subPhases' => fn ($query) => $query->visibleTo($user),
            'client',
            'contract',
            'projectManager',
            'approvedEstimate',
        ];

        if ($user?->can('view_craftsman_assignments')) {
            $relations['craftsmanAssignments'] = fn ($query) => $query->with('craftsman');
        }

        return $this->getRecord()->load($relations);
    }

    /** The custody forecast for the KPI tile, for those who see money on a custody project. */
    public function custody(): ?array
    {
        $forecast = app(CustodyForecast::class);
        $project = $this->getRecord();

        return auth()->user()?->canSeeProjectFinancials() && $forecast->applies($project) ? $forecast->for($project) : null;
    }

    /** @return list<array{level: string, icon: string, title: string, detail: ?string, section: string, url: string}> */
    public function alerts(): array
    {
        return $this->alertsCache ??= app(ProjectAlerts::class)->for($this->getRecord(), auth()->user());
    }

    /**
     * A card per section the user can open, with a couple of numbers and what waits there.
     *
     * @return list<array{key: string, label: string, icon: string, url: string, stats: list<array{0: string, 1: string}>, badge: int, current: bool}>
     */
    public function sectionCards(): array
    {
        $project = $this->getRecord();
        $counts = app(ProjectAlerts::class)->countsBySection($this->alerts());
        $current = $this->currentSection();
        $cards = [];

        foreach (ProjectSections::visibleManagers($project) as $key => $managers) {
            $definition = ProjectSections::all()[$key];

            $cards[] = [
                'key' => $key,
                'label' => $definition['label'],
                'icon' => $definition['icon'],
                'url' => ProjectSections::url($project, $key),
                'stats' => $this->statsFor($key, $project),
                'badge' => $counts[$key] ?? 0,
                'current' => $key === $current,
            ];
        }

        return $cards;
    }

    /** Where the project is now: design until the client approves it, then takeoff until the BOQ, then execution. */
    public function currentSection(): ?string
    {
        $project = $this->getRecord();

        $designOpen = ProjectSubPhase::query()
            ->whereIn('project_phase_id', $project->phases()->select('id'))
            ->where('requires_client_approval', true)
            ->where('status', '!=', 'approved')
            ->exists();

        return match (true) {
            $designOpen => 'design',
            $project->approved_estimate_id === null => 'takeoff',
            default => 'execution',
        };
    }

    /** @return list<array{0: string, 1: string}> label and value */
    protected function statsFor(string $section, Project $project): array
    {
        $money = (bool) auth()->user()?->canSeeProjectFinancials();
        $subPhases = fn () => ProjectSubPhase::query()->whereIn('project_phase_id', $project->phases()->select('id'));

        return match ($section) {
            'design' => (function () use ($project, $subPhases) {
                $stages = $subPhases()->where('requires_client_approval', true);
                $total = (clone $stages)->count();

                return [
                    ['مراحل اعتمدها العميل', (clone $stages)->where('status', 'approved')->count().' من '.$total],
                    ['مع العميل دلوقتي', (string) DesignDeliverable::query()->where('project_id', $project->id)->where('status', DeliverableStatus::WithClient)->count()],
                ];
            })(),
            'takeoff' => [
                ['الفراغات', (string) TakeoffSpace::query()->where('project_id', $project->id)->count()],
                ['بنود المشروع', (string) ProjectItem::query()->where('project_id', $project->id)->count()],
                ['المقايسة', $project->approvedEstimate
                    ? 'معتمدة v'.$project->approvedEstimate->version
                    : ($project->estimates()->latest('id')->first()?->status?->getLabel() ?? 'لسه')],
            ],
            'execution' => (function () use ($project, $subPhases) {
                $total = $subPhases()->count();

                return [
                    ['بنود خلصت', $subPhases()->where('status', 'approved')->count().' من '.$total],
                    ['الجدول التفصيلي', match (true) {
                        $project->schedule_approved_at !== null => 'معتمد',
                        ProjectItem::query()->where('project_id', $project->id)->whereNotNull('planned_start')->exists() => 'مستني اعتماد',
                        default => 'لسه متعملش',
                    }],
                ];
            })(),
            'phases' => [
                ['مراحل خلصت', $project->phases()->where(fn ($q) => $q->where('status', 'completed')->orWhere('progress_percentage', '>=', 100))->count().' من '.$project->phases()->count()],
                ['المرحلة الحالية', $project->currentPhase()?->name ?? '—'],
            ],
            'supply' => array_values(array_filter([
                ['طلبات توريد مفتوحة', (string) MaterialRequest::query()->where('project_id', $project->id)
                    ->whereIn('status', [MaterialRequestStatus::Draft, MaterialRequestStatus::Submitted, MaterialRequestStatus::Approved])->count()],
                ['أوامر شراء مفتوحة', (string) PurchaseOrder::query()->where('project_id', $project->id)
                    ->whereIn('status', [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent, PurchaseOrderStatus::PartiallyReceived])->count()],
                $money && $project->approvedEstimate && (float) $project->approvedEstimate->cost_total > 0
                    ? ['المصروف من الميزانية', number_format((float) $project->total_expenses_amount / (float) $project->approvedEstimate->cost_total * 100, 0).'%']
                    : null,
            ])),
            'accounts' => array_values(array_filter([
                ['دفعات اتحصّلت', ProjectPaymentMilestone::query()->where('project_id', $project->id)->whereNotNull('paid_at')->count()
                    .' من '.ProjectPaymentMilestone::query()->where('project_id', $project->id)->count()],
                $money ? ['رصيد العهدة', number_format((float) $project->client_balance, 0).' ج.م'] : null,
            ])),
            'activity' => (function () use ($project) {
                $last = ProjectActivityLog::query()->where('project_id', $project->id)->latest('id')->first();

                return [
                    ['آخر حاجة', $last?->title ?? '—'],
                    ['امتى', $last?->created_at?->diffForHumans() ?? '—'],
                ];
            })(),
            default => [],
        };
    }
}
