<?php

namespace App\Services\Notifications;

use App\Filament\Client\Resources\ProjectResource as ClientProjectResource;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Support\ProjectSections;
use App\Models\Project;
use Throwable;

/** Where a notification takes you: the project's page for the right section. */
class Links
{
    /**
     * The project's overview, or one of its section pages.
     *
     * @param  ?string  $section  design | takeoff | execution | phases | supply | accounts | activity
     */
    public static function project(Project|int $project, ?string $section = null): ?string
    {
        $page = $section !== null && array_key_exists($section, ProjectSections::all()) ? ProjectSections::all()[$section]['route'] : 'view';

        return self::safely(fn () => ProjectResource::getUrl($page, [
            'record' => $project instanceof Project ? $project->getKey() : $project,
        ], panel: 'admin'));
    }

    public static function clientProject(Project|int $project): ?string
    {
        return self::safely(fn () => ClientProjectResource::getUrl('view', [
            'record' => $project instanceof Project ? $project->getKey() : $project,
        ], panel: 'client'));
    }

    public static function resource(string $resource, string $page, array $parameters = []): ?string
    {
        return self::safely(fn () => $resource::getUrl($page, $parameters, panel: 'admin'));
    }

    private static function safely(callable $url): ?string
    {
        try {
            return $url();
        } catch (Throwable) {
            return null;
        }
    }
}
