<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable, HasRoles;

    /** @var array<int, true>|null ids of projects this user may see (memoized per request) */
    private ?array $visibleProjectIds = null;

    protected $fillable = [
        'name',
        'email',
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
