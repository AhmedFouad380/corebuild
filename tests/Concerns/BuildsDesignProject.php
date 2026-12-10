<?php

namespace Tests\Concerns;

use App\Enums\EstimateStatus;
use App\Enums\MaterialUnit;
use App\Enums\ServiceScope;
use App\Enums\TakeoffBasis;
use App\Enums\TakeoffSpaceType;
use App\Enums\WorkSection;
use App\Models\DesignDeliverable;
use App\Models\Estimate;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectSubPhase;
use App\Models\ProjectTemplate;
use App\Models\TakeoffSpace;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\DesignDeliverableService;
use App\Services\EstimateService;
use App\Services\ProjectCloneService;
use App\Services\TakeoffApprovalService;
use Database\Seeders\DesignProjectTemplateSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * A design project cloned from the "تصميم داخلي" template, and helpers that walk it through
 * its stages the way the screens do. Needs BuildsFinanceFixtures and an acting admin.
 */
trait BuildsDesignProject
{
    protected Project $project;

    protected User $client;

    /** @var list<ProjectSubPhase> visit, 2D, 3D, full 2D, takeoff, BOQ, schedule */
    protected array $stages = [];

    protected function makeDesignProject(ServiceScope $scope = ServiceScope::DesignExecution): void
    {
        Storage::fake('public');
        $this->seed(DesignProjectTemplateSeeder::class);

        $this->project = $this->makeProject();
        $this->project->update(['service_scope' => $scope, 'status' => 'planned', 'project_type' => 'finishing', 'area_m2' => 100]);
        app(ProjectCloneService::class)->cloneTemplateToProject(
            $this->project,
            ProjectTemplate::where('name', DesignProjectTemplateSeeder::NAME)->firstOrFail(),
        );
        $this->stages = ProjectSubPhase::sequentialChain($this->project->id)->all();

        $this->client = $this->userWithRole('client');
        $this->project->client->update(['user_id' => $this->client->id]);
    }

    protected function stage(int $index): ProjectSubPhase
    {
        return $this->stages[$index]->fresh();
    }

    /** Approves the visit, the 2D, the 3D (one space) and the full 2D, through their real flows. */
    protected function approveDesignStages(): void
    {
        $this->stages[0]->startWork('2027-01-01', 2);
        $this->stages[0]->markAsApproved(auth()->id());

        $deliverables = app(DesignDeliverableService::class);
        $this->approveDeliverable($this->stage(1)->deliverables()->first());
        [$space] = $deliverables->addDeliverables($this->stage(2), ['ريسبشن']);
        $this->approveDeliverable($space);
        $this->approveDeliverable($this->stage(3)->deliverables()->first());
    }

    protected function approveDeliverable(DesignDeliverable $deliverable): void
    {
        $path = "design/{$this->project->id}/".uniqid().'.pdf';
        Storage::disk('public')->put($path, '%PDF');

        $service = app(DesignDeliverableService::class);
        $service->addVersion($deliverable->refresh(), [$path], [$path => 'drawing.pdf'], null, auth()->user());
        $service->decide($deliverable->refresh(), true, null, $this->client);
    }

    /** A priced floor-tile item and a bedroom using it. */
    protected function addTakeoff(): TakeoffSpace
    {
        $tile = Material::create(['name' => 'بورسلين', 'unit' => MaterialUnit::SquareMeter, 'current_price' => 300]);
        $floor = WorkItem::create(['code' => 'WI-TILE-FLOOR', 'name' => 'بورسلين أرضيات', 'unit' => MaterialUnit::SquareMeter, 'section' => WorkSection::Flooring, 'labor_rate' => 60]);
        $floor->materials()->create(['material_id' => $tile->id, 'quantity_per_unit' => 1, 'waste_percent' => 10]);

        $space = $this->project->takeoffSpaces()->create(['name' => 'نوم', 'type' => TakeoffSpaceType::Bedroom, 'length' => 4, 'width' => 5, 'height' => 3]);
        $space->items()->create(['work_item_id' => $floor->id, 'basis' => TakeoffBasis::FloorArea]);

        return $space;
    }

    /** Both approvals, by two different people. */
    protected function approveTakeoff(): void
    {
        $service = app(TakeoffApprovalService::class);
        $service->approve($this->project, 'site', $this->userWithRole('supervisor'));
        $service->approve($this->project, 'office', $this->userWithRole('project_manager'));
    }

    /** Pushes the takeoff into the project items, issues the estimate, and the client approves it. */
    protected function approveEstimate(): Estimate
    {
        $takeoff = app(\App\Services\TakeoffService::class);
        $takeoff->apply($this->project, $takeoff->comparison($this->project)->keys()->all());

        $estimates = app(EstimateService::class);
        $estimate = $estimates->issue($this->project->fresh(), ['duration_months' => 3]);
        $estimates->send($estimate->fresh());
        $estimates->decide($estimate->fresh(), EstimateStatus::Approved, $this->client, null, '10.0.0.1');

        return $estimate->fresh();
    }
}
