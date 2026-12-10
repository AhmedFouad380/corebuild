<?php

namespace Tests\Feature;

use App\Enums\TransactionDirection;
use App\Enums\TransactionStatus;
use App\Enums\TreasuryPurpose;
use App\Enums\TreasuryTransactionType;
use App\Exceptions\BusinessRuleException;
use App\Models\ClientPayment;
use App\Models\CompanyExpense;
use App\Models\EmployeeAdvance;
use App\Models\Payroll;
use App\Models\ProjectExpense;
use App\Models\Treasury;
use App\Models\TreasuryTransaction;
use App\Models\UserSalaryProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class TreasuryLedgerTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Treasury $company;

    private Treasury $custody;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->userWithRole('admin'));
        $this->company = $this->makeTreasury(TreasuryPurpose::CompanyMain, 50_000);
        $this->custody = $this->makeTreasury(TreasuryPurpose::ClientCustody);
    }

    private function payment(float $amount): ClientPayment
    {
        $project = $this->makeProject();

        return ClientPayment::create([
            'project_id' => $project->id,
            'client_id' => $project->client_id,
            'payment_reference' => 'RCP-'.uniqid(),
            'amount' => $amount,
            'payment_date' => now(),
        ]);
    }

    private function expense(array $attributes = []): ProjectExpense
    {
        $project = $this->makeProject();

        return ProjectExpense::create($attributes + [
            'project_id' => $project->id,
            'title' => 'خامات',
            'expense_date' => now(),
            'amount' => 1_000,
            'management_fee_rate' => 10,
            'payment_source' => 'client_custody',
            'status' => 'approved',
        ]);
    }

    public function test_opening_balance_is_posted_once(): void
    {
        $this->assertSame(50_000.0, $this->balanceOf($this->company));
        $this->assertSame(1, $this->company->transactions()->count());
    }

    public function test_client_payment_edit_reverses_and_reposts(): void
    {
        $payment = $this->payment(10_000);
        $this->assertSame(10_000.0, $this->balanceOf($this->custody));

        $payment->update(['amount' => 12_500]);

        $this->assertSame(12_500.0, $this->balanceOf($this->custody));
        $transactions = $payment->treasuryTransactions()->orderBy('id')->get();
        $this->assertCount(3, $transactions); // original, reversal, new posting
        $this->assertSame(TransactionStatus::Reversed, $transactions[0]->status);
        $this->assertSame(TreasuryTransactionType::Reversal, $transactions[1]->transaction_type);
        $this->assertSame($transactions[0]->id, $transactions[1]->reversal_of_id);
    }

    public function test_saving_without_money_changes_does_not_post_again(): void
    {
        $payment = $this->payment(10_000);
        $payment->update(['notes' => 'ملاحظة جديدة']);

        $this->assertSame(1, $payment->treasuryTransactions()->count());
    }

    public function test_deleting_a_client_payment_reverses_it(): void
    {
        $payment = $this->payment(10_000);
        $payment->delete();

        $this->assertSame(0.0, $this->balanceOf($this->custody));

        $payment->restore();
        $this->assertSame(10_000.0, $this->balanceOf($this->custody));
    }

    public function test_pending_expense_is_posted_only_when_approved(): void
    {
        $this->payment(5_000);
        $expense = $this->expense(['status' => 'pending_review']);
        $this->assertSame(5_000.0, $this->balanceOf($this->custody));

        $expense->update(['status' => 'approved']);

        $this->assertSame(4_000.0, $this->balanceOf($this->custody));
        $this->assertNotNull($expense->fresh()->approved_by);
    }

    public function test_company_fund_expense_comes_out_of_the_company_treasury(): void
    {
        $this->expense(['payment_source' => 'company_fund']);

        $this->assertSame(49_000.0, $this->balanceOf($this->company));
        $this->assertSame(0.0, $this->balanceOf($this->custody));
    }

    public function test_supervisor_pocket_expense_does_not_touch_treasuries(): void
    {
        $expense = $this->expense(['payment_source' => 'supervisor_pocket']);

        $this->assertSame(50_000.0, $this->balanceOf($this->company));
        $this->assertSame(0, $expense->treasuryTransactions()->count());
    }

    public function test_outflow_larger_than_balance_is_refused_and_rolled_back(): void
    {
        $this->payment(500);

        try {
            // Filament wraps every save in a transaction; do the same here.
            DB::transaction(fn () => $this->expense(['amount' => 1_000]));
            $this->fail('Expected an insufficient balance error.');
        } catch (BusinessRuleException) {
        }

        $this->assertSame(500.0, $this->balanceOf($this->custody));
        $this->assertSame(0, ProjectExpense::count());
    }

    public function test_approving_a_company_expense_from_the_list_posts_it(): void
    {
        $expense = CompanyExpense::create([
            'title' => 'إيجار المكتب',
            'amount' => 3_000,
            'expense_date' => now(),
            'status' => 'pending_approval',
        ]);
        $this->assertSame(50_000.0, $this->balanceOf($this->company));
        $this->assertStringStartsWith('CEXP-', $expense->expense_number);

        $expense->update(['status' => 'approved']);

        $this->assertSame(47_000.0, $this->balanceOf($this->company));
    }

    public function test_posted_transactions_cannot_be_edited_or_deleted(): void
    {
        $transaction = $this->company->transactions()->first();

        $this->assertThrows(fn () => $transaction->update(['amount' => 1]), BusinessRuleException::class);
        $this->assertThrows(fn () => $transaction->delete(), BusinessRuleException::class);
        $this->assertSame('50000.00', $transaction->fresh()->amount);
    }

    public function test_transaction_numbers_are_unique_and_final(): void
    {
        $this->payment(100);
        $this->payment(200);

        $numbers = TreasuryTransaction::pluck('transaction_number');
        $this->assertSame($numbers->count(), $numbers->unique()->count());
        $this->assertTrue($numbers->every(fn ($n) => str_starts_with($n, 'TRX-')));
    }

    public function test_transfers_check_the_source_balance(): void
    {
        $this->assertThrows(fn () => $this->custody->transferTo($this->company, 100), BusinessRuleException::class);

        $this->company->transferTo($this->custody, 20_000);
        $this->assertSame(30_000.0, $this->balanceOf($this->company));
        $this->assertSame(20_000.0, $this->balanceOf($this->custody));
    }

    public function test_payroll_is_paid_only_through_mark_as_paid(): void
    {
        $employee = $this->userWithRole('worker');
        UserSalaryProfile::create(['user_id' => $employee->id, 'basic_salary' => 8_000, 'is_active' => true]);

        $payroll = Payroll::create(['title' => 'رواتب', 'month' => 9, 'year' => 2026, 'status' => 'draft']);
        $payroll->generateForEmployees();

        $this->assertThrows(fn () => $payroll->update(['status' => 'paid']), BusinessRuleException::class);

        $payroll->markAsPaid();

        $this->assertSame('paid', $payroll->fresh()->status);
        $this->assertSame(42_000.0, $this->balanceOf($this->company));
        $this->assertThrows(fn () => $payroll->fresh()->delete(), BusinessRuleException::class);
        $this->assertThrows(fn () => $payroll->items()->first()->update(['bonus_amount' => 500]), BusinessRuleException::class);
    }

    public function test_advance_disbursement_and_cash_repayment(): void
    {
        $advance = EmployeeAdvance::create([
            'user_id' => $this->userWithRole('worker')->id,
            'amount' => 6_000,
            'request_date' => now(),
            'installments_count' => 3,
        ]);
        $this->assertSame(50_000.0, $this->balanceOf($this->company));

        $advance->update(['status' => 'disbursed', 'disbursement_date' => now()]);
        $advance->generateInstallments();
        $this->assertSame(44_000.0, $this->balanceOf($this->company));

        $advance->installments()->first()->update([
            'status' => 'paid_manually',
            'treasury_id' => $this->company->id,
            'paid_date' => now(),
        ]);
        $this->assertSame(46_000.0, $this->balanceOf($this->company));

        // Money has come back: the advance can no longer be cancelled or deleted.
        $this->assertThrows(fn () => $advance->fresh()->update(['status' => 'cancelled']), BusinessRuleException::class);
        $this->assertThrows(fn () => $advance->fresh()->delete(), BusinessRuleException::class);
    }

    public function test_reconcile_command_finds_and_fixes_unposted_documents(): void
    {
        $payment = $this->payment(1_000);
        // Simulate a legacy record: undo its posting behind the ledger's back.
        DB::table('treasury_transactions')->where('sourceable_id', $payment->id)
            ->where('sourceable_type', ClientPayment::class)->delete();
        DB::table('treasuries')->where('id', $this->custody->id)->update(['current_balance' => 0]);

        $this->artisan('treasury:reconcile')->assertFailed();
        $this->artisan('treasury:reconcile --fix')->assertSuccessful();

        $this->assertSame(1_000.0, $this->balanceOf($this->custody));
        $this->artisan('treasury:reconcile')->assertSuccessful();
    }

    public function test_reversal_direction_is_opposite_of_original(): void
    {
        $payment = $this->payment(700);
        $payment->delete();

        $reversal = TreasuryTransaction::where('transaction_type', TreasuryTransactionType::Reversal)->sole();
        $this->assertSame(TransactionDirection::Outflow, $reversal->type);
    }
}
