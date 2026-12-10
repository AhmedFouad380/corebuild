<?php

namespace App\Models;

use App\Enums\TransactionDirection;
use App\Enums\TreasuryPurpose;
use App\Enums\TreasuryTransactionType;
use App\Enums\TreasuryType;
use App\Exceptions\BusinessRuleException;
use App\Services\TreasuryLedger;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Treasury extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'purpose',
        'type',
        'bank_name',
        'account_number',
        'iban',
        'opening_balance',
        'current_balance',
        'currency',
        'is_primary',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'purpose' => TreasuryPurpose::class,
        'type' => TreasuryType::class,
        'opening_balance' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted()
    {
        static::creating(function ($treasury) {
            $treasury->current_balance = 0.00;
        });

        // The opening balance is posted once at creation; afterwards the balance only moves
        // through transactions.
        static::updating(function ($treasury) {
            if ($treasury->isDirty('opening_balance')) {
                $treasury->opening_balance = $treasury->getOriginal('opening_balance');
            }
        });

        static::deleting(function ($treasury) {
            if (round((float) $treasury->current_balance, 2) != 0.0) {
                throw BusinessRuleException::locked("لا يمكن حذف الخزينة [{$treasury->name}] ورصيدها ليس صفراً. حوّل رصيدها إلى خزينة أخرى أولاً.");
            }
        });

        static::created(function ($treasury) {
            if ((float) $treasury->opening_balance > 0) {
                $treasury->recordTransaction(
                    transactionType: TreasuryTransactionType::CapitalDeposit,
                    amount: (float) $treasury->opening_balance,
                    title: 'إيداع الرصيد الافتتاحي / رأس المال التأسيسي'
                );
            }
        });
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(TreasuryTransaction::class)->orderBy('id', 'desc');
    }

    public function clientPayments(): HasMany
    {
        return $this->hasMany(ClientPayment::class);
    }

    public function projectExpenses(): HasMany
    {
        return $this->hasMany(ProjectExpense::class);
    }

    public function companyExpenses(): HasMany
    {
        return $this->hasMany(CompanyExpense::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(Payroll::class);
    }

    public function employeeAdvances(): HasMany
    {
        return $this->hasMany(EmployeeAdvance::class);
    }

    /**
     * Record a transaction in this treasury (locked, balance-checked). See TreasuryLedger.
     */
    public function recordTransaction(
        TreasuryTransactionType $transactionType,
        float $amount,
        string $title,
        ?string $description = null,
        ?TransactionDirection $direction = null,
        ?Model $sourceable = null,
        ?int $projectId = null,
        ?int $counterpartTreasuryId = null,
        ?string $paymentReference = null,
        ?string $receiptFile = null,
        ?int $createdBy = null
    ): TreasuryTransaction {
        return app(TreasuryLedger::class)->post(
            treasury: $this,
            type: $transactionType,
            amount: $amount,
            title: $title,
            description: $description,
            direction: $direction,
            sourceable: $sourceable,
            projectId: $projectId,
            counterpartTreasuryId: $counterpartTreasuryId,
            paymentReference: $paymentReference,
            receiptFile: $receiptFile,
            createdBy: $createdBy,
        );
    }

    /**
     * Deposit Owner Capital / Financing
     */
    public function depositCapital(float $amount, string $title = 'إيداع رأس مال / تمويل من المالك', ?string $notes = null, ?string $receipt = null): TreasuryTransaction
    {
        return $this->recordTransaction(
            transactionType: TreasuryTransactionType::CapitalDeposit,
            amount: $amount,
            title: $title,
            description: $notes,
            direction: TransactionDirection::Inflow,
            receiptFile: $receipt
        );
    }

    /**
     * Owner Profit / Capital Withdrawal
     */
    public function withdrawOwner(float $amount, string $title = 'مسحوبات أرباح للمالك', ?string $notes = null, ?string $receipt = null): TreasuryTransaction
    {
        return $this->recordTransaction(
            transactionType: TreasuryTransactionType::OwnerWithdrawal,
            amount: $amount,
            title: $title,
            description: $notes,
            direction: TransactionDirection::Outflow,
            receiptFile: $receipt
        );
    }

    /**
     * Transfer funds between two treasuries
     */
    public function transferTo(Treasury $destinationTreasury, float $amount, string $reason = 'تحويل بين الخزائن'): void
    {
        if ($destinationTreasury->is($this)) {
            throw new BusinessRuleException('لا يمكن التحويل من الخزينة إلى نفسها.');
        }

        DB::transaction(function () use ($destinationTreasury, $amount, $reason) {
            // 1. Outflow from this treasury
            $this->recordTransaction(
                transactionType: TreasuryTransactionType::TransferOut,
                amount: $amount,
                title: "تحويل صادر إلى [{$destinationTreasury->name}]",
                description: $reason,
                direction: TransactionDirection::Outflow,
                counterpartTreasuryId: $destinationTreasury->id
            );

            // 2. Inflow into destination treasury
            $destinationTreasury->recordTransaction(
                transactionType: TreasuryTransactionType::TransferIn,
                amount: $amount,
                title: "تحويل وارد من [{$this->name}]",
                description: $reason,
                direction: TransactionDirection::Inflow,
                counterpartTreasuryId: $this->id
            );
        });
    }

    /**
     * Transfer project management fee profits from custody treasury to company treasury
     */
    public function transferProjectProfits(
        Treasury $companyTreasury,
        Project $project,
        float $amount,
        string $reason = 'تحويل أتعاب إشراف وأرباح مستحقة من المشروع'
    ): void {
        DB::transaction(function () use ($companyTreasury, $project, $amount, $reason) {
            // 1. Outflow from Custody Treasury (profit transfer out)
            $this->recordTransaction(
                transactionType: TreasuryTransactionType::ProfitTransferOut,
                amount: $amount,
                title: "تحويل أرباح إشراف مشروع [{$project->name}] إلى خزينة الشركة",
                description: $reason,
                direction: TransactionDirection::Outflow,
                sourceable: $project,
                projectId: $project->id,
                counterpartTreasuryId: $companyTreasury->id
            );

            // 2. Inflow to Company Treasury (profit transfer in)
            $companyTreasury->recordTransaction(
                transactionType: TreasuryTransactionType::ProfitTransferIn,
                amount: $amount,
                title: "استلام أرباح إشراف من عهدة مشروع [{$project->name}]",
                description: $reason,
                direction: TransactionDirection::Inflow,
                sourceable: $project,
                projectId: $project->id,
                counterpartTreasuryId: $this->id
            );
        });
    }

    /**
     * Get default company main treasury
     */
    public static function getCompanyMainTreasury(): ?self
    {
        return static::where('purpose', TreasuryPurpose::CompanyMain)->where('is_active', true)->first()
            ?? static::where('is_primary', true)->first()
            ?? static::first();
    }

    /**
     * Get default client custody treasury
     */
    public static function getClientCustodyTreasury(): ?self
    {
        return static::where('purpose', TreasuryPurpose::ClientCustody)->where('is_active', true)->first()
            ?? static::where('is_primary', true)->first()
            ?? static::first();
    }
}
