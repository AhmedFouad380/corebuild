<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAvatar
{
    use HasFactory, HasRoles, Notifiable;

    /** @var array<int, true>|null ids of projects this user may see (memoized per request) */
    private ?array $visibleProjectIds = null;

    protected $fillable = [
        'name',
        'email',
        'job_title',
        'phone',
        'avatar_path',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** The uploaded photo, or null for Filament's initials avatar. */
    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /**
     * - admin panel: staff only, i.e. at least one role other than "client".
     * - client portal: the "client" role and a linked client record (clients.user_id).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'client') {
            return $this->hasRole('client') && $this->client()->exists();
        }

        return $this->roles()->where('name', '!=', 'client')->exists();
    }

    /**
     * Whether this user may see the given project (see Project::scopeVisibleTo).
     */
    public function canAccessProject(Project|int|null $project): bool
    {
        if ($this->can('view_all_projects')) {
            return true;
        }

        $id = $project instanceof Project ? $project->getKey() : $project;
        if ($id === null) {
            return false;
        }

        $this->visibleProjectIds ??= array_fill_keys(
            Project::query()->visibleTo($this)->pluck('id')->all(),
            true,
        );

        return isset($this->visibleProjectIds[(int) $id]);
    }

    /**
     * Project and phase progress percentages, the progress chart and the progress report.
     */
    public function canSeeProjectProgress(): bool
    {
        return $this->can('view_project_progress');
    }

    /**
     * Project money figures: totals, supervision fee rate and amounts, custody balance.
     */
    public function canSeeProjectFinancials(): bool
    {
        return $this->can('view_project_financials');
    }

    /**
     * Drop the memoized project list (after assignments change in the same request).
     */
    public function forgetVisibleProjects(): void
    {
        $this->visibleProjectIds = null;
    }

    public function client()
    {
        return $this->hasOne(Client::class);
    }

    public function salaryProfile()
    {
        return $this->hasOne(UserSalaryProfile::class);
    }

    public function advances()
    {
        return $this->hasMany(EmployeeAdvance::class);
    }

    public function payrollItems()
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function companyExpenses()
    {
        return $this->hasMany(CompanyExpense::class, 'created_by');
    }
}
