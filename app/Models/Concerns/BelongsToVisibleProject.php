<?php

namespace App\Models\Concerns;

use App\Exceptions\BusinessRuleException;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * A record that belongs to a project (project_id column). Its visibility follows the
 * project's (Project::scopeVisibleTo), and a logged-in user can only attach it to a project
 * they can see, whatever form the request comes from.
 */
trait BelongsToVisibleProject
{
    public static function bootBelongsToVisibleProject(): void
    {
        static::saving(function ($model) {
            $user = auth()->user();

            if ($user instanceof User && $model->isDirty('project_id') && ! $user->canAccessProject($model->project_id)) {
                throw BusinessRuleException::locked('لا يمكنك التسجيل على مشروع غير مسند إليك.');
            }
        });
    }

    /**
     * Leaves out records of deleted projects: their money no longer counts in totals,
     * though the rows are kept in case the project is restored.
     */
    public function scopeInLiveProjects(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('project_id'), Project::query()->select('id'));
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null || $user->can('view_all_projects')) {
            return $query;
        }

        return $query->whereIn('project_id', Project::query()->visibleTo($user)->select('id'));
    }
}
