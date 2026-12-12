<?php

namespace App\Models;

use App\Enums\CraftsmanAssignmentStatus;
use App\Enums\CraftsmanRateType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\BelongsToVisibleProject;
use App\Services\CraftsmanPaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A craftsman booked on a project phase (optionally a sub-phase) for a period.
 * The period is inclusive: 10 days starting on the 1st ends on the 10th.
 */
class CraftsmanAssignment extends Model
{
    use BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'craftsman_id',
        'project_phase_id',
        'project_sub_phase_id',
        'scope',
        'start_date',
        'duration_days',
        'end_date',
        'actual_start_date',
        'actual_end_date',
        'status',
        'rate_type',
        'agreed_amount',
        'unit_rate',
        'agreed_quantity',
        'advance_amount',
        'retention_percent',
        'budget_line_id',
        'final_amount',
        'handed_over_at',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'actual_start_date' => 'date',
        'actual_end_date' => 'date',
        'duration_days' => 'integer',
        'status' => CraftsmanAssignmentStatus::class,
        'rate_type' => CraftsmanRateType::class,
        'agreed_amount' => 'decimal:2',
        'unit_rate' => 'decimal:2',
        'agreed_quantity' => 'decimal:3',
        'advance_amount' => 'decimal:2',
        'retention_percent' => 'decimal:2',
        'final_amount' => 'decimal:2',
        'handed_over_at' => 'date',
    ];

    protected $attributes = [
        'status' => 'planned',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $assignment) {
            $assignment->created_by ??= auth()->id();
        });

        static::saving(function (self $assignment) {
            // By the unit or by the day, the total is the rate times the quantity.
            if ($assignment->usesUnitRate() && $assignment->unit_rate !== null && $assignment->agreed_quantity !== null) {
                $assignment->agreed_amount = round((float) $assignment->unit_rate * (float) $assignment->agreed_quantity, 2);
            }

            $assignment->normalizeSchedule();
            $assignment->alignPhases();
            $assignment->stampActualDates();
        });

        static::saved(fn (self $assignment) => app(CraftsmanPaymentService::class)->syncAdvance($assignment));
    }

    public static function endDateFor(Carbon|string $start, int $durationDays): Carbon
    {
        return Carbon::parse($start)->startOfDay()->addDays(max(1, $durationDays) - 1);
    }

    /**
     * Other bookings of the same craftsman (any project) that still occupy his time and
     * share at least one day with the given period.
     */
    public static function overlapsFor(int $craftsmanId, Carbon|string $start, Carbon|string $end, ?int $ignoreId = null): Collection
    {
        return static::query()
            ->with('project:id,name')
            ->where('craftsman_id', $craftsmanId)
            ->whereIn('status', CraftsmanAssignmentStatus::occupying())
            ->whereDate('start_date', '<=', Carbon::parse($end)->toDateString())
            ->whereDate('end_date', '>=', Carbon::parse($start)->toDateString())
            ->when($ignoreId, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->orderBy('start_date')
            ->get();
    }

    public function overlaps(): Collection
    {
        if (! in_array($this->status, CraftsmanAssignmentStatus::occupying(), true)) {
            return new Collection;
        }

        return static::overlapsFor($this->craftsman_id, $this->start_date, $this->end_date, $this->getKey());
    }

    public function isLate(): bool
    {
        return in_array($this->status, CraftsmanAssignmentStatus::occupying(), true)
            && $this->end_date->lt(today());
    }

    /**
     * Short timing hint for the tables: "يبدأ بعد 3 يوم", "باقي 5 يوم", "متأخر 2 يوم".
     */
    public function timingLabel(): string
    {
        $today = today();

        return match (true) {
            $this->status === CraftsmanAssignmentStatus::Completed => $this->actual_end_date && $this->actual_end_date->gt($this->end_date)
                ? 'خلّص متأخر '.$this->end_date->diffInDays($this->actual_end_date).' يوم'
                : 'خلّص في الميعاد',
            $this->status === CraftsmanAssignmentStatus::Cancelled => 'ملغي',
            $this->isLate() => 'متأخر '.(int) $this->end_date->diffInDays($today).' يوم',
            $this->start_date->gt($today) => 'يبدأ بعد '.(int) $today->diffInDays($this->start_date).' يوم',
            default => 'باقي '.((int) $today->diffInDays($this->end_date) + 1).' يوم',
        };
    }

    /** Share of the period already elapsed (0-100), for the timeline bars. */
    public function elapsedPercent(): int
    {
        if ($this->status === CraftsmanAssignmentStatus::Completed) {
            return 100;
        }

        $today = today();

        if ($today->lt($this->start_date)) {
            return 0;
        }

        return (int) min(100, round(($this->start_date->diffInDays($today) + 1) / max(1, $this->duration_days) * 100));
    }

    private function normalizeSchedule(): void
    {
        if ($this->duration_days === null || $this->duration_days < 1) {
            throw BusinessRuleException::locked('مدة شغل الصنايعي لازم تكون يوم واحد على الأقل.');
        }

        $this->end_date = static::endDateFor($this->start_date, $this->duration_days);
    }

    // A sub-phase decides the phase; both must belong to this project.
    private function alignPhases(): void
    {
        if ($this->project_sub_phase_id) {
            $subPhase = ProjectSubPhase::with('phase:id,project_id')->find($this->project_sub_phase_id);

            if ($subPhase === null || (int) $subPhase->phase?->project_id !== (int) $this->project_id) {
                throw BusinessRuleException::locked('البند التنفيذي المختار مش تبع المشروع ده.');
            }

            $this->project_phase_id = $subPhase->project_phase_id;
        }

        if ($this->project_phase_id
            && ! ProjectPhase::whereKey($this->project_phase_id)->where('project_id', $this->project_id)->exists()) {
            throw BusinessRuleException::locked('المرحلة المختارة مش تبع المشروع ده.');
        }
    }

    private function stampActualDates(): void
    {
        if (! $this->isDirty('status')) {
            return;
        }

        if ($this->status === CraftsmanAssignmentStatus::Active) {
            $this->actual_start_date ??= today();
        }

        // Closed without being marked as started: assume he started as planned.
        if ($this->status === CraftsmanAssignmentStatus::Completed) {
            $this->actual_start_date ??= $this->start_date->min(today());
            $this->actual_end_date ??= today();
        }
    }

    /** By the unit or by the day: what he earns is a rate times a quantity. */
    public function usesUnitRate(): bool
    {
        return in_array($this->rate_type, [CraftsmanRateType::PerUnit, CraftsmanRateType::Daily], true);
    }

    /** The settled total after handover, or the agreed one before it. */
    public function contractTotal(): float
    {
        return (float) ($this->final_amount ?? $this->agreed_amount ?? 0);
    }

    /** What he was actually handed so far. */
    public function paidTotal(): float
    {
        return round((float) $this->payments()->where('status', CraftsmanPayment::PAID)->sum('paid_amount'), 2);
    }

    /** Payments worked out but not handed over yet. */
    public function pendingTotal(): float
    {
        return round((float) $this->payments()->where('status', CraftsmanPayment::DUE)->sum('due_amount'), 2);
    }

    public function balance(): float
    {
        return round($this->contractTotal() - $this->paidTotal(), 2);
    }

    public function isSettled(): bool
    {
        return $this->final_amount !== null;
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CraftsmanPayment::class);
    }

    public function budgetLine(): BelongsTo
    {
        return $this->belongsTo(BudgetLine::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function craftsman(): BelongsTo
    {
        return $this->belongsTo(Craftsman::class)->withTrashed();
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(ProjectPhase::class, 'project_phase_id');
    }

    public function subPhase(): BelongsTo
    {
        return $this->belongsTo(ProjectSubPhase::class, 'project_sub_phase_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
