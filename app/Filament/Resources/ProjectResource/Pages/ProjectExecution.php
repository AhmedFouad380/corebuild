<?php

namespace App\Filament\Resources\ProjectResource\Pages;

class ProjectExecution extends ProjectSectionPage
{
    protected static string $section = 'execution';

    protected static array $headerActionNames = ['initial_schedule', 'start_execution'];
}
