<?php

namespace App\Models;

use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment to a craftsman on a booking: the advance, a progress claim, or the final
 * settlement at handover. "due_amount" is what the system worked out; "paid_amount" is what he
 * was actually handed (more or less), and only that reaches the project's expenses.
 */
class CraftsmanPayment extends Model
{
    use BelongsToVisibleProject;

    public const ADVANCE = 'advance';

    public const PROGRESS = 'progress';

    public const FINAL = 'final';

    public const DUE = 'due';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    public const KINDS = [
        self::ADVANCE => 'مقدم',
        self::PROGRESS => 'دفعة بالإنجاز',
        self::FINAL => 'تسوية بعد الاستلام',
    ];

    public const STATUSES = [
        self::DUE => ['مستحقة', 'warning'],
        self::PAID => ['اتصرفت', 'success'],
        self::CANCELLED => ['اتلغت', 'gray'],
    ];

    protected $fillable = [
        'craftsman_assignment_id', 'project_id', 'craftsman_id', 'kind', 'title',
        'progress_percent', 'work_quantity', 'earned_amount', 'due_amount', 'due_date',
        'status', 'paid_amount', 'paid_at', 'project_expense_id', 'created_by', 'paid_by',
        'reminded_at', 'notes',
    ];

    protected $casts = [
        'progress_percent' => 'decimal:2',
        'work_quantity' => 'decimal:3',
        'earned_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'due_date' => 'date',
        'paid_at' => 'date',
        'reminded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $payment) {
            $payment->created_by ??= auth()->id();
        });

        // A new due date deserves a new reminder.
        static::saving(function (self $payment) {
            if ($payment->exists && $payment->isDirty('due_date')) {
                $payment->reminded_at = null;
            }
        });
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('status', self::DUE);
    }

    public function isDue(): bool
    {
        return $this->status === self::DUE;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /** Paid minus due: positive when he got more than was due. */
    public function difference(): ?float
    {
        return $this->paid_amount === null ? null : round((float) $this->paid_amount - (float) $this->due_amount, 2);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(CraftsmanAssignment::class, 'craftsman_assignment_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function craftsman(): BelongsTo
    {
        return $this->belongsTo(Craftsman::class)->withTrashed();
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ProjectExpense::class, 'project_expense_id');
    }
}
