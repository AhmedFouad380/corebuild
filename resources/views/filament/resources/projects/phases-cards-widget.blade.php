<x-filament-widgets::widget>
    @php
        $project = $this->getProject();
    @endphp

    @if($project)
        @include('filament.resources.projects.phases-cards-view', ['project' => $project, 'showSummary' => $this->showSummary])
    @endif
</x-filament-widgets::widget>
