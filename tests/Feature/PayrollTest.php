<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Filament\Resources\PayrollResource;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Payroll;
use App\Models\Treasury;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    private Treasury $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('admin'));
        $this->company = $this->makeTreasury(TreasuryPurpose::CompanyMain, 100_000);
    }

    private function employee(float $basic, float $allowances = 0, float $fixed = 0, array $extra = []): Employee
    {
        return Employee::create($extra + ['name' => 'موظف '.uniqid(), 'basic_salary' => $basic, 'allowances' => $allowances, 'fixed_deductions' => $fixed]);
    }

    /** An advance paid out in $count monthly installments starting with the given month. */
    private function advance(Employee $employee, float $amount, int $count, string $firstMonth): EmployeeAdvance
    {
        $advance = EmployeeAdvance::create([
            'employee_id' => $employee->id,
            'amount' => $amount,
            'request_date' => '2026-12-01',
            'installments_count' => $count,
            'first_deduction_date' => $firstMonth,
        ]);
        $advance->update(['status' => 'disbursed', 'disbursement_date' => '2026-12-01']);
        $advance->generateInstallments();

        return $advance->fresh();
    }

    private function payroll(int $month, int $year = 2027): Payroll
    {
        $payroll = Payroll::create(['title' => "رواتب {$month}", 'month' => $month, 'year' => $year, 'status' => 'draft']);
        $payroll->generateForEmployees();

        return $payroll->fresh();
    }

    public function test_employees_are_not_users_and_get_a_code(): void
    {
        $employee = $this->employee(6_000);

        $this->assertNull($employee->user_id);
        $this->assertSame(sprintf('EMP-%04d', $employee->id), $employee->code);
    }

    public function test_each_employee_is_paid_their_salary_and_the_installment_is_deducted(): void
    {
        $ali = $this->employee(10_000, 1_500, 500);
        $mona = $this->employee(6_000);
        $this->advance($ali, 3_000, 3, '2027-01-01');

        $payroll = $this->payroll(1);
        $aliLine = $payroll->items()->where('employee_id', $ali->id)->first();
        $monaLine = $payroll->items()->where('employee_id', $mona->id)->first();

        $this->assertSame(1_000.0, (float) $aliLine->advance_deduction);
        $this->assertSame(10_000.0, (float) $aliLine->net_salary); // 10,000 + 1,500 - 500 - 1,000
        $this->assertSame(6_000.0, (float) $monaLine->net_salary);
        $this->assertSame(16_000.0, (float) $payroll->net_total);
        $this->assertSame(1_000.0, (float) $payroll->total_advance_deductions);
    }

    public function test_paying_settles_the_installment_and_the_next_month_takes_the_next_one(): void
    {
        $ali = $this->employee(8_000);
        $advance = $this->advance($ali, 3_000, 3, '2027-01-01');

        $january = $this->payroll(1);
        $january->markAsPaid();

        $this->assertSame(2_000.0, (float) $advance->fresh()->remaining_amount);
        $this->assertSame(100_000 - 3_000 - 7_000.0, $this->balanceOf($this->company));

        $february = $this->payroll(2);
        $this->assertSame(1_000.0, (float) $february->items()->first()->advance_deduction);
        $this->assertSame(1, $advance->installments()->where('status', 'deducted_from_payroll')->count());
    }

    public function test_an_installment_that_was_missed_is_taken_with_this_months_one(): void
    {
        $ali = $this->employee(8_000);
        $this->advance($ali, 2_000, 2, '2027-01-01');

        // No payroll in January: March takes both installments.
        $this->assertSame(2_000.0, (float) $this->payroll(3)->items()->first()->advance_deduction);
    }

    public function test_installments_due_after_the_month_wait(): void
    {
        $ali = $this->employee(8_000);
        $this->advance($ali, 2_000, 2, '2027-05-01');

        $this->assertSame(0.0, (float) $this->payroll(4)->items()->first()->advance_deduction);
    }

    public function test_an_installment_bigger_than_the_salary_is_postponed(): void
    {
        $ali = $this->employee(3_000);
        $this->advance($ali, 5_000, 1, '2027-01-01');

        $line = $this->payroll(1)->items()->first();

        $this->assertSame(0.0, (float) $line->advance_deduction);
        $this->assertSame(3_000.0, (float) $line->net_salary);
        $this->assertSame(5_000.0, app(PayrollService::class)->postponed($line));
    }

    public function test_bonuses_and_penalties_stay_when_the_payroll_is_recalculated(): void
    {
        $ali = $this->employee(8_000);
        $payroll = $this->payroll(1);
        $line = $payroll->items()->first();
        $line->update(['bonus_amount' => 500, 'penalties_amount' => 200]);

        $ali->update(['basic_salary' => 9_000]);
        $payroll->generateForEmployees();

        $line->refresh();
        $this->assertSame(9_000.0, (float) $line->basic_salary);
        $this->assertSame(9_300.0, (float) $line->net_salary);
    }

    public function test_only_staff_of_that_month_are_included(): void
    {
        $this->employee(5_000);
        $this->employee(5_000, extra: ['is_active' => false]);
        $this->employee(5_000, extra: ['hire_date' => '2027-03-01']);
        $this->employee(5_000, extra: ['end_date' => '2026-12-31']);

        $this->assertSame(1, $this->payroll(1)->items()->count());
    }

    public function test_deleting_a_draft_payroll_frees_its_installments(): void
    {
        $ali = $this->employee(8_000);
        $this->advance($ali, 1_000, 1, '2027-01-01');

        $this->payroll(1)->delete();

        $this->assertSame(1_000.0, (float) $this->payroll(1)->items()->first()->advance_deduction);
    }

    public function test_an_installment_paid_in_cash_is_not_deducted_again_at_payment(): void
    {
        $ali = $this->employee(8_000);
        $advance = $this->advance($ali, 1_000, 1, '2027-01-01');
        $payroll = $this->payroll(1);

        $advance->installments()->first()->update(['status' => 'paid_manually', 'treasury_id' => $this->company->id, 'paid_date' => now()]);
        $payroll->markAsPaid();

        $this->assertSame(8_000.0, (float) $payroll->fresh()->net_total);
        $this->assertSame(0.0, (float) $payroll->items()->first()->advance_deduction);
    }

    public function test_the_payroll_sheet_and_slips_print(): void
    {
        $ali = $this->employee(8_000, extra: ['name' => 'علي حسن']);
        $this->advance($ali, 1_000, 1, '2027-01-01');
        $payroll = $this->payroll(1);

        $this->get(route('payrolls.print', $payroll))->assertOk()->assertSee('علي حسن')->assertSee('7,000.00');
        $this->get(route('payrolls.print', ['payroll' => $payroll, 'mode' => 'slips']))->assertOk()->assertSee('صافي المرتب');
        $this->get(route('payrolls.print', ['payroll' => $payroll, 'format' => 'xlsx']))->assertOk()->assertDownload();

        $this->actingAs($this->userWithRole('worker'))->get(route('payrolls.print', $payroll))->assertForbidden();
    }

    public function test_the_create_page_lists_the_employees_and_what_they_will_get(): void
    {
        $ali = $this->employee(8_000, 1_000, 300, ['name' => 'علي حسن']);
        $this->employee(5_000, extra: ['name' => 'كريم عادل']);
        $this->advance($ali, 1_000, 2, now()->startOfMonth()->toDateString());

        $this->get(PayrollResource::getUrl('create'))
            ->assertOk()
            ->assertSee('علي حسن')
            ->assertSee('كريم عادل')
            ->assertSee('8,200.00')   // 8,000 + 1,000 - 300 - 500
            ->assertSee('13,200.00'); // with كريم's 5,000
    }

    public function test_the_preview_matches_the_payroll_that_gets_created(): void
    {
        $ali = $this->employee(3_000, 500, 200);
        $this->employee(6_000);
        $this->advance($ali, 2_000, 2, '2027-01-01');
        $this->advance($ali, 9_000, 1, '2027-01-01');

        $preview = app(PayrollService::class)->preview(1, 2027);
        $payroll = $this->payroll(1);

        $this->assertSame(array_sum(array_column($preview, 'net')), (float) $payroll->net_total);
        $this->assertSame(array_sum(array_column($preview, 'advance')), (float) $payroll->total_advance_deductions);
        $this->assertSame(9_000.0, array_sum(array_column($preview, 'postponed')));
    }
}
