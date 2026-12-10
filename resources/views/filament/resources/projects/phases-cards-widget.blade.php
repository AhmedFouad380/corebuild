<x-filament-widgets::widget>
    @php
        $project = $this->getProject();
    @endphp

    @if($project)
        @include('filament.resources.projects.phases-cards-view', ['project' => $project])
    @endif
</x-filament-widgets::widget>
