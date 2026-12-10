<?php

namespace App\Models;

use App\Enums\EstimateStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\BelongsToVisibleProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A locked, numbered version of a project's bill of quantities, with the price risk reserve
 * and the company fee. Built and changed only by EstimateService.
 *
 * Pricing models:
 *  - cost_plus_percent / hybrid ("transparent"): the client sees the estimated cost, the fee
 *    (on the actual cost only) and the risk reserve as a separate, refundable line.
 *  - fixed_price ("embedded"): the reserve and the fee are inside each item's price.
 */
class Estimate extends Model
{
    use BelongsToVisibleProject;

    protected $fillable = [
        'project_id',
        'client_id',
        'number',
        'version',
        'status',
        'pricing_model',
        'expected_start_date',
        'duration_months',
        'material_risk_percent',
        'labor_risk_percent',
        'monthly_escalation_percent',
        'fee_percent',
        'valid_until',
        'terms',
        'notes',
        'issued_by',
        'issued_at',
    ];

    protected $casts = [
        'status' => EstimateStatus::class,
        'expected_start_date' => 'date',
        'duration_months' => 'decimal:1',
        'material_risk_percent' => 'decimal:2',
        'labor_risk_percent' => 'decimal:2',
        'monthly_escalation_percent' => 'decimal:2',
        'fee_percent' => 'decimal:2',
        'materials_total' => 'decimal:2',
        'labor_total' => 'decimal:2',
        'cost_total' => 'decimal:2',
        'risk_total' => 'decimal:2',
        'fee_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
        'valid_until' => 'date',
        'issued_at' => 'datetime',
        'sent_at' => 'datetime',
        'decided_at' => 'datetime',
        'superseded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Issued figures are final; only the workflow columns may change afterwards.
        static::updating(function (Estimate $estimate) {
            $locked = ['project_id', 'number', 'version', 'pricing_model', 'expected_start_date', 'duration_months',
                'material_risk_percent', 'labor_risk_percent', 'monthly_escalation_percent', 'fee_percent'];

            if ($estimate->isDirty($locked)) {
                throw BusinessRuleException::locked('بيانات المقايسة الصادرة لا تتعدل. أصدر نسخة جديدة من بنود المشروع.');
            }
        });

        static::deleting(function () {
            throw BusinessRuleException::locked('المقايسة الصادرة لا تُحذف. أصدر نسخة أحدث وستُلغى القديمة تلقائياً.');
        });
    }

    public function isTransparent(): bool
    {
        return $this->pricing_model !== 'fixed_price';
    }

    public function isEditable(): bool
    {
        return $this->status === EstimateStatus::Issued;
    }

    public function pricingModelLabel(): string
    {
        return match ($this->pricing_model) {
            'fixed_price' => 'سعر ثابت (مقطوعية)',
            'hybrid' => 'مختلط',
            default => 'بالتكلفة الفعلية + نسبة الإشراف',
        };
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
