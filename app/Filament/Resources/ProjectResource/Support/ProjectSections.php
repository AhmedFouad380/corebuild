<?php

namespace App\Filament\Resources\ProjectResource\Support;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages;
use App\Filament\Resources\ProjectResource\RelationManagers;
use App\Models\Project;

/**
 * The project's sections, in the order of its life. Each one is its own page in the project's
 * side menu: the overview, then design, takeoff, execution, phases, supply, accounts and activity.
 */
class ProjectSections
{
    /** @return array<string, array{label: string, icon: string, page: class-string, route: string, managers: list<class-string>}> */
    public static function all(): array
    {
        return [
            'design' => [
                'label' => 'التصميم',
                'icon' => 'heroicon-o-paint-brush',
                'page' => Pages\ProjectDesign::class,
                'route' => 'design',
                'managers' => [RelationManagers\DesignDeliverablesStepperRelationManager::class],
            ],
            'takeoff' => [
                'label' => 'الحصر والمقايسة',
                'icon' => 'heroicon-o-square-3-stack-3d',
                'page' => Pages\ProjectTakeoff::class,
                'route' => 'takeoff',
                'managers' => [
                    RelationManagers\TakeoffSpacesRelationManager::class,
                    RelationManagers\DrawingAnalysesRelationManager::class,
                    RelationManagers\ProjectItemsRelationManager::class,
                    RelationManagers\EstimatesRelationManager::class,
                ],
            ],
            'execution' => [
                'label' => 'التنفيذ',
                'icon' => 'heroicon-o-wrench-screwdriver',
                'page' => Pages\ProjectExecution::class,
                'route' => 'execution',
                'managers' => [
                    RelationManagers\ScheduleRelationManager::class,
                    RelationManagers\SubPhasesRelationManager::class,
                    RelationManagers\CraftsmanAssignmentsRelationManager::class,
                ],
            ],
            'phases' => [
                'label' => 'مراحل المشروع',
                'icon' => 'heroicon-o-squares-2x2',
                'page' => Pages\ProjectPhases::class,
                'route' => 'phases',
                'managers' => [RelationManagers\PhasesRelationManager::class],
            ],
            'supply' => [
                'label' => 'التوريد والميزانية',
                'icon' => 'heroicon-o-truck',
                'page' => Pages\ProjectSupply::class,
                'route' => 'supply',
                'managers' => [
                    RelationManagers\BudgetRelationManager::class,
                    RelationManagers\MaterialRequestsRelationManager::class,
                    RelationManagers\PurchaseOrdersRelationManager::class,
                    RelationManagers\ExpensesRelationManager::class,
                ],
            ],
            'accounts' => [
                'label' => 'الحسابات',
                'icon' => 'heroicon-o-banknotes',
                'page' => Pages\ProjectAccounts::class,
                'route' => 'accounts',
                'managers' => [
                    RelationManagers\PaymentMilestonesRelationManager::class,
                    RelationManagers\ClientPaymentsRelationManager::class,
                    RelationManagers\CraftsmanPaymentsRelationManager::class,
                    RelationManagers\CraftsmanAssignmentsRelationManager::class,
                ],
            ],
            'activity' => [
                'label' => 'النشاط',
                'icon' => 'heroicon-o-clock',
                'page' => Pages\ProjectActivity::class,
                'route' => 'activity',
                'managers' => [RelationManagers\ActivityLogsRelationManager::class],
            ],
        ];
    }

    /**
     * The sections this user can open, each with the tabs it can see. Supply waits for the
     * approved estimate in a project with design: before it there is nothing to order.
     *
     * @return array<string, list<class-string>> section key => visible relation managers
     */
    public static function visibleManagers(Project $project): array
    {
        $visible = [];

        foreach (static::all() as $section => $definition) {
            if ($section === 'supply' && $project->service_scope?->includesDesign() && $project->approved_estimate_id === null) {
                continue;
            }

            $managers = array_values(array_filter(
                $definition['managers'],
                fn (string $manager): bool => $manager::canViewForRecord($project, $definition['page']),
            ));

            // The phases page shows the cards even to someone who cannot manage the phases.
            if ($managers !== [] || $section === 'phases') {
                $visible[$section] = $managers;
            }
        }

        return $visible;
    }

    public static function isVisible(Project $project, string $section): bool
    {
        return array_key_exists($section, static::visibleManagers($project));
    }

    /** The section page, opened on one of its tabs when given. */
    public static function url(Project $project, string $section, ?string $manager = null): string
    {
        $definition = static::all()[$section];
        $url = ProjectResource::getUrl($definition['route'], ['record' => $project]);

        if ($manager !== null) {
            $index = array_search($manager, static::visibleManagers($project)[$section] ?? [], true);

            if ($index !== false) {
                $url .= '?activeRelationManager='.$index;
            }
        }

        return $url;
    }
}
