<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\ProjectSubPhase;
use App\Models\ProjectSubPhaseQuestion;
use App\Models\ProjectTemplate;
use Illuminate\Support\Facades\DB;

class ProjectCloneService
{
    /**
     * Clone template phases, sub-phases, and questions to a given project.
     */
    public function cloneTemplateToProject(Project $project, ProjectTemplate $template): void
    {
        DB::transaction(function () use ($project, $template) {
            $template->load(['phases.subPhases.questions']);

            // Phases cloned into a project that already has some (execution after design) go after them.
            $offset = (int) $project->phases()->max('order_index');

            foreach ($template->phases as $phaseTemplate) {
                $projectPhase = ProjectPhase::create([
                    'project_id' => $project->id,
                    'supervisor_id' => null, // Can be assigned later
                    'name' => $phaseTemplate->name,
                    'description' => $phaseTemplate->description,
                    'weight' => $phaseTemplate->default_weight,
                    'progress_percentage' => 0.00,
                    'order_index' => $phaseTemplate->order_index + $offset,
                    'is_sequential' => (bool) $phaseTemplate->is_sequential,
                    'status' => 'pending',
                ]);

                foreach ($phaseTemplate->subPhases as $subPhaseTemplate) {
                    $projectSubPhase = ProjectSubPhase::create([
                        'project_phase_id' => $projectPhase->id,
                        'assigned_to' => null, // Can be assigned later
                        'name' => $subPhaseTemplate->name,
                        'description' => $subPhaseTemplate->description,
                        'weight' => $subPhaseTemplate->default_weight,
                        'order_index' => $subPhaseTemplate->order_index,
                        'duration_days' => $subPhaseTemplate->duration_days ?? 3,
                        'action_type' => $subPhaseTemplate->action_type,
                        'requires_client_approval' => (bool) $subPhaseTemplate->requires_client_approval,
                        'free_revisions' => $subPhaseTemplate->free_revisions,
                        'per_space' => (bool) $subPhaseTemplate->per_space,
                        'completes_on' => $subPhaseTemplate->completes_on,
                        'status' => 'pending',
                        'is_completed' => false,
                    ]);

                    // A stage approved by the client as a whole gets its deliverable right away;
                    // per-space stages (3D) get one per space when the designer lists them.
                    if ($projectSubPhase->requires_client_approval && ! $projectSubPhase->per_space) {
                        $projectSubPhase->deliverables()->create([
                            'project_id' => $project->id,
                            'title' => $projectSubPhase->name,
                            'free_revisions' => $projectSubPhase->free_revisions,
                        ]);
                    }

                    foreach ($subPhaseTemplate->questions as $questionTemplate) {
                        ProjectSubPhaseQuestion::create([
                            'project_sub_phase_id' => $projectSubPhase->id,
                            'question_text' => $questionTemplate->question_text,
                            'question_type' => $questionTemplate->question_type,
                            'options' => $questionTemplate->options,
                            'requires_attachment' => $questionTemplate->requires_attachment,
                            'attachment_instructions' => $questionTemplate->attachment_instructions,
                            'is_required' => $questionTemplate->is_required,
                            'order_index' => $questionTemplate->order_index,
                        ]);
                    }
                }
            }

            // Log activity
            $project->activityLogs()->create([
                'user_id' => auth()->id(),
                'event_type' => 'template_cloned',
                'title' => 'تم إنشاء شجرة المراحل من القالب',
                'description' => "تم استنساخ شجرة المراحل والأسئلة بنجاح من قالب: {$template->name}",
            ]);
        });
    }

    /**
     * A project with design starts with the design phases (visit, 2D, 3D, full 2D, takeoff and
     * BOQ), whatever template was picked. Its execution phases come later, from the approved
     * estimate (ExecutionPhasesBuilder). Returns false when it already has design phases.
     */
    public function addDesignStages(Project $project): bool
    {
        if (! $project->service_scope?->includesDesign() || $project->phases()->where('is_sequential', true)->exists()) {
            return false;
        }

        (new \Database\Seeders\DesignProjectTemplateSeeder)->run();

        $template = ProjectTemplate::query()
            ->where('is_active', true)
            ->where('service_scope', \App\Enums\ServiceScope::Design->value)
            ->orderByRaw('name = ? desc', [\Database\Seeders\DesignProjectTemplateSeeder::NAME])
            ->first();

        if (! $template) {
            return false;
        }

        $this->cloneTemplateToProject($project, $template);
        $project->forceFill(['project_template_id' => $template->id])->saveQuietly();

        return true;
    }
}
