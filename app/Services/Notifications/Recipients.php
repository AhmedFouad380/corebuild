<?php

namespace App\Services\Notifications;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who a notification goes to, described by role in the work rather than by name:
 *
 *   Recipients::staff()->permission('approve_expenses')->projectTeam()
 *   Recipients::client()
 *
 * Staff notifications also reach every admin (they see everything). Staff without access to the
 * project are left out, so a notification never reveals a project someone cannot open. The
 * person who caused the event is left out too (Notifier).
 */
class Recipients
{
    /** @var list<string> */
    private array $permissions = [];

    /** @var list<int> */
    private array $userIds = [];

    private bool $team = false;

    private bool $admins = true;

    private function __construct(private readonly bool $forClient) {}

    public static function staff(): self
    {
        return new self(false);
    }

    /** The project's client, on the client portal. */
    public static function client(): self
    {
        return new self(true);
    }

    /** Staff holding any of these permissions. */
    public function permission(string ...$permissions): self
    {
        array_push($this->permissions, ...$permissions);

        return $this;
    }

    /** The project manager and the supervisors of its phases. */
    public function projectTeam(): self
    {
        $this->team = true;

        return $this;
    }

    public function users(User|int|null ...$users): self
    {
        foreach ($users as $user) {
            if ($user !== null) {
                $this->userIds[] = $user instanceof User ? $user->getKey() : $user;
            }
        }

        return $this;
    }

    /** Every admin, and nobody else. */
    public static function admins(): self
    {
        return new self(false);
    }

    /** Leave the admins out (they are told separately, at another time). */
    public function withoutAdmins(): self
    {
        $this->admins = false;

        return $this;
    }

    public function isForClient(): bool
    {
        return $this->forClient;
    }

    /** @return Collection<int, User> */
    public function resolve(?Project $project): Collection
    {
        if ($this->forClient) {
            $clientUserId = $project?->client?->user_id;

            return $clientUserId ? User::whereKey($clientUserId)->get() : collect();
        }

        $ids = collect($this->userIds);

        if ($this->permissions !== []) {
            $ids = $ids->merge(User::permission($this->permissions)->pluck('id'));
        }

        if ($this->team && $project !== null) {
            $ids = $ids->push($project->project_manager_id)
                ->merge($project->phases()->whereNotNull('supervisor_id')->pluck('supervisor_id'));
        }

        if ($this->admins) {
            $ids = $ids->merge(User::role('admin')->pluck('id'));
        }

        return User::whereKey($ids->filter()->unique()->all())
            ->get()
            ->reject(fn (User $user) => $user->hasRole('client'))
            ->filter(fn (User $user) => $project === null || $user->canAccessProject($project))
            ->values();
    }
}
