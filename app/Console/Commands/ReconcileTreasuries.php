<?php

namespace App\Console\Commands;

use App\Enums\TransactionDirection;
use App\Exceptions\BusinessRuleException;
use App\Models\AdvanceInstallment;
use App\Models\ClientPayment;
use App\Models\CompanyExpense;
use App\Models\EmployeeAdvance;
use App\Models\Payroll;
use App\Models\ProjectExpense;
use App\Models\Treasury;
use App\Services\TreasuryLedger;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Checks that treasuries match their documents:
 *  1. each treasury balance equals the sum of its transactions;
 *  2. each expense / payment / payroll / advance has exactly the posting its state requires.
 *
 * Read-only by default. With --fix, missing postings are created and stale ones reversed.
 */
class ReconcileTreasuries extends Command
{
    protected $signature = 'treasury:reconcile {--fix : Post or reverse transactions so documents and treasuries match}';

    protected $description = 'Compare treasury balances and documents with the ledger, and optionally fix differences';

    /** @var list<class-string<Model>> */
    private const SOURCES = [
        ClientPayment::class,
        ProjectExpense::class,
        CompanyExpense::class,
        EmployeeAdvance::class,
        AdvanceInstallment::class,
        Payroll::class,
    ];

    public function handle(TreasuryLedger $ledger): int
    {
        $fix = (bool) $this->option('fix');
        $problems = 0;

        $this->info('1) أرصدة الخزائن مقارنة بمجموع الحركات');
        // Deleted treasuries are history; only live ones must balance.
        foreach (Treasury::all() as $treasury) {
            $ledgerCents = 0;
            foreach ($treasury->transactions()->withTrashed()->get(['type', 'amount']) as $trx) {
                $cents = TreasuryLedger::toCents($trx->amount);
                $ledgerCents += $trx->type === TransactionDirection::Inflow ? $cents : -$cents;
            }
            $balanceCents = TreasuryLedger::toCents($treasury->current_balance);

            if ($ledgerCents !== $balanceCents) {
                $problems++;
                $this->warn(sprintf('  [%s] الرصيد المسجل %s ≠ مجموع الحركات %s',
                    $treasury->name, number_format($balanceCents / 100, 2), number_format($ledgerCents / 100, 2)));
            }
        }

        $this->info('2) المستندات مقارنة بقيود الخزينة');
        foreach (self::SOURCES as $class) {
            $query = $class::query();
            if (method_exists($class, 'bootSoftDeletes')) {
                $query->withTrashed();
            }

            foreach ($query->cursor() as $source) {
                if ($ledger->isInSync($source)) {
                    continue;
                }

                $problems++;
                $label = class_basename($class).' #'.$source->getKey();
                $isTrashed = method_exists($source, 'trashed') && $source->trashed();
                $desired = $isTrashed ? null : $source->toTreasuryPosting();
                $this->warn("  {$label}: ".($desired
                    ? "يحتاج قيد {$desired->direction->getLabel()} بمبلغ ".number_format($desired->amount, 2)
                    : 'عليه قيد لم يعد مطلوباً'));

                if ($fix) {
                    try {
                        $ledger->sync($source);
                        $this->line('    ✔ تم التصحيح');
                    } catch (BusinessRuleException $e) {
                        $this->error('    ✘ '.$e->getMessage());
                    }
                }
            }
        }

        if ($problems === 0) {
            $this->info('لا توجد فروقات.');
        } elseif (! $fix) {
            $this->comment("عدد الفروقات: {$problems}. شغّل الأمر مع --fix لتصحيح قيود المستندات (فروقات الأرصدة في القسم 1 تحتاج مراجعة يدوية).");
        }

        return $problems === 0 || $fix ? self::SUCCESS : self::FAILURE;
    }
}
