<?php

namespace App\Models;

use App\Enums\ServiceScope;
use App\Enums\TreasuryTransactionType;
use App\Traits\LogsProjectActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Project extends Model
{
    use LogsProjectActivity, SoftDeletes;

    protected $fillable = [
        'contract_id',
        'client_id',
        'project_template_id',
        'project_manager_id',
        'project_code',
        'name',
        'project_type',
        'service_scope',
        'area_m2',
        'design_fee',
        'management_fee_percentage',
        'total_expenses_amount',
        'total_management_fees',
        'total_cost_to_client',
        'total_paid_by_client',
        'client_balance',
        'location_address',
        'latitude',
        'longitude',
        'start_date',
        'expected_end_date',
        'actual_end_date',
        'progress_percentage',
        'status',
        'notes',
    ];

    // budget_total, contingency_total and budget_locked_at are written by ProjectBudgetService only.

    protected $casts = [
        'management_fee_percentage' => 'decimal:2',
        'total_expenses_amount' => 'decimal:2',
        'total_management_fees' => 'decimal:2',
        'total_cost_to_client' => 'decimal:2',
        'total_paid_by_client' => 'decimal:2',
        'client_balance' => 'decimal:2',
        'progress_percentage' => 'decimal:2',
        'start_date' => 'date',
        'expected_end_date' => 'date',
        'actual_end_date' => 'date',
        'budget_total' => 'decimal:2',
        'contingency_total' => 'decimal:2',
        'budget_locked_at' => 'datetime',
        'schedule_approved_at' => 'datetime',
        'custody_low_alerted_at' => 'datetime',
        'execution_started_at' => 'date',
        'service_scope' => ServiceScope::class,
        'area_m2' => 'decimal:2',
        'design_fee' => 'decimal:2',
    ];

    /**
     * Projects a user may see. Users with view_all_projects see everything; everyone else
     * (supervisors, workers) only sees projects they manage, supervise a phase of, or have
     * a sub-phase assigned in. A client user sees the projects of their client record.
     * Without a user (console, seeders) nothing is filtered.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null || $user->can('view_all_projects')) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user) {
            $query->where('project_manager_id', $user->id)
                ->orWhereHas('client', fn (Builder $client) => $client->where('user_id', $user->id))
                ->orWhereHas('phases', fn (Builder $phases) => $phases
                    ->where('supervisor_id', $user->id)
                    ->orWhereHas('subPhases', fn (Builder $subPhases) => $subPhases->where('assigned_to', $user->id)));
        });
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function template()
    {
        return $this->belongsTo(ProjectTemplate::class, 'project_template_id');
    }

    public function projectManager()
    {
        return $this->belongsTo(User::class, 'project_manager_id');
    }

    /**
     * Running projects that are late: past the delivery date, or with a sub-phase past its
     * expected end (same rule as isScheduleDelayed()).
     */
    public function scopeDelayed(Builder $query): Builder
    {
        $today = today()->toDateString();

        return $query
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->where(function (Builder $query) use ($today) {
                $query->whereDate('expected_end_date', '<', $today)
                    ->orWhereHas('subPhases', fn (Builder $subPhases) => $subPhases
                        ->whereIn('project_sub_phases.status', ['in_progress', 'submitted'])
                        ->whereDate('project_sub_phases.expected_end_date', '<', $today));
            });
    }

    public function phases()
    {
        return $this->hasMany(ProjectPhase::class)->orderBy('order_index');
    }

    public function scheduleApprover()
    {
        return $this->belongsTo(User::class, 'schedule_approved_by');
    }

    public function designDeliverables()
    {
        return $this->hasMany(DesignDeliverable::class);
    }

    public function paymentMilestones()
    {
        return $this->hasMany(ProjectPaymentMilestone::class)->orderBy('sort_order')->orderBy('id');
    }

    public function materialRequests()
    {
        return $this->hasMany(MaterialRequest::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function subPhases()
    {
        return $this->hasManyThrough(ProjectSubPhase::class, ProjectPhase::class);
    }

    public function estimates()
    {
        return $this->hasMany(Estimate::class)->orderByDesc('version');
    }

    public function approvedEstimate()
    {
        return $this->belongsTo(Estimate::class, 'approved_estimate_id');
    }

    public function craftsmanAssignments()
    {
        return $this->hasMany(CraftsmanAssignment::class)->orderBy('start_date')->orderBy('id');
    }

    public function craftsmanPayments()
    {
        return $this->hasMany(CraftsmanPayment::class);
    }

    public function takeoffSpaces()
    {
        return $this->hasMany(TakeoffSpace::class)->orderBy('sort_order')->orderBy('id');
    }

    public function drawingAnalyses()
    {
        return $this->hasMany(DrawingAnalysis::class)->latest('id');
    }

    public function budgetLines()
    {
        return $this->hasMany(BudgetLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function hasBudget(): bool
    {
        return $this->budget_locked_at !== null;
    }

    public function items()
    {
        return $this->hasMany(ProjectItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function expenses()
    {
        return $this->hasMany(ProjectExpense::class);
    }

    public function clientPayments()
    {
        return $this->hasMany(ClientPayment::class);
    }

    public function expenseClaims()
    {
        return $this->hasMany(ExpenseClaim::class);
    }

    public function activityLogs()
    {
        return $this->hasMany(ProjectActivityLog::class)->latest();
    }

    /**
     * Recalculate overall project progress from phases
     */
    public function recalculateProgress(): void
    {
        $phases = $this->phases()->get();
        $totalProjectProgress = 0.00;

        foreach ($phases as $phase) {
            // (Phase Progress * Phase Weight) / 100
            $totalProjectProgress += ($phase->progress_percentage * ($phase->weight / 100));
        }

        $this->progress_percentage = min(100.00, round($totalProjectProgress, 2));
        $this->saveQuietly();
    }

    /**
     * Recalculate financial summary (expenses, fees, payments, balance)
     */
    public function recalculateFinancials(): void
    {
        $totalExpenses = (float) $this->expenses()->where('status', 'approved')->sum('amount');
        $totalFees = (float) $this->expenses()->where('status', 'approved')->sum('management_fee_amount');
        $totalCost = $totalExpenses + $totalFees;
        $totalPaid = (float) $this->clientPayments()->sum('amount');
        $balance = $totalPaid - $totalCost; // Positive = advance remaining, Negative = client owes

        $this->total_expenses_amount = $totalExpenses;
        $this->total_management_fees = $totalFees;
        $this->total_cost_to_client = $totalCost;
        $this->total_paid_by_client = $totalPaid;
        $this->client_balance = $balance;
        $this->saveQuietly();
    }

    public function treasuryTransactions()
    {
        return $this->hasMany(TreasuryTransaction::class);
    }

    /**
     * Total management fee profits transferred from custody to company treasury
     */
    public function getTransferredManagementFeesAttribute(): float
    {
        return (float) $this->treasuryTransactions()
            ->where('transaction_type', TreasuryTransactionType::ProfitTransferOut)
            ->sum('amount');
    }

    /**
     * Accrued management fees ready to be transferred to company treasury
     */
    public function getTransferableManagementFeesAttribute(): float
    {
        return max(0, (float) $this->total_management_fees - $this->transferred_management_fees);
    }

    /**
     * Get count of active delayed sub-phases in this project
     */
    public function getDelayedSubPhasesCountAttribute(): int
    {
        $count = 0;
        $today = Carbon::today();

        foreach ($this->phases as $phase) {
            foreach ($phase->subPhases as $subPhase) {
                if (($subPhase->status === 'in_progress' || $subPhase->status === 'submitted')
                    && $subPhase->expected_end_date
                    && $today->isAfter($subPhase->expected_end_date)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Check if project is overdue overall or has delayed subphases
     */
    public function isScheduleDelayed(): bool
    {
        if ($this->status === 'completed') {
            return false;
        }

        if ($this->expected_end_date && Carbon::today()->isAfter($this->expected_end_date)) {
            return true;
        }

        return $this->delayed_sub_phases_count > 0;
    }

    /** Days left to the delivery date; negative when late, null without a date or once done. */
    public function daysToDelivery(): ?int
    {
        if (! $this->expected_end_date || in_array($this->status, ['completed', 'cancelled'], true)) {
            return null;
        }

        return (int) today()->diffInDays($this->expected_end_date, false);
    }

    /** Share of the planned period already used (0-100), to compare with the progress. */
    public function timeElapsedPercent(): ?int
    {
        if (! $this->start_date || ! $this->expected_end_date || $this->expected_end_date->lte($this->start_date)) {
            return null;
        }

        if ($this->status === 'completed') {
            return 100;
        }

        $total = $this->start_date->diffInDays($this->expected_end_date);
        $used = $this->start_date->diffInDays(today(), false);

        return (int) max(0, min(100, round($used / $total * 100)));
    }

    /** The first phase that is not finished yet (phases must be loaded in order). */
    public function currentPhase(): ?ProjectPhase
    {
        return $this->phases->first(fn (ProjectPhase $phase) => $phase->status !== 'completed' && (float) $phase->progress_percentage < 100);
    }
}
