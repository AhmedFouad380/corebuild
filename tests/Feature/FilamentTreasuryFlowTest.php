<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Filament\Resources\CompanyExpenseResource;
use App\Filament\Resources\CompanyExpenseResource\Pages\CreateCompanyExpense;
use App\Filament\Resources\CompanyExpenseResource\Pages\ListCompanyExpenses;
use App\Models\CompanyExpense;
use App\Models\CompanyExpenseCategory;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class FilamentTreasuryFlowTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    public function test_refused_posting_rolls_back_the_page_save_and_notifies(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $treasury = $this->makeTreasury(TreasuryPurpose::CompanyMain, 1_000);
        $category = CompanyExpenseCategory::create(['name' => 'تشغيل']);

        Livewire::test(CreateCompanyExpense::class)
            ->fillForm([
                'company_expense_category_id' => $category->id,
                'title' => 'أجهزة',
                'amount' => 5_000,
                'expense_date' => now()->toDateString(),
                'treasury_id' => $treasury->id,
                'payment_method' => 'cash',
                'status' => 'approved',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified(Notification::make()
                ->title('تعذر إتمام العملية')
                ->body('رصيد الخزينة ['.$treasury->name.'] غير كافٍ لإتمام العملية. الرصيد المتاح: 1,000.00 ج.م، والمطلوب: 5,000.00 ج.م.')
                ->danger()
                ->persistent());

        $this->assertSame(0, CompanyExpense::count());
        $this->assertSame(1_000.0, $this->balanceOf($treasury));
    }

    public function test_approve_action_needs_permission_and_posts(): void
    {
        $this->actingAs($this->userWithRole('admin'));
        $treasury = $this->makeTreasury(TreasuryPurpose::CompanyMain, 1_000);
        $expense = CompanyExpense::create([
            'title' => 'إيجار', 'amount' => 400, 'expense_date' => now(),
            'treasury_id' => $treasury->id, 'status' => 'pending_approval',
        ]);

        $this->actingAs($this->userWithRole('project_manager'));
        // project_manager has no company-expense permissions at all.
        $this->get(CompanyExpenseResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->userWithRole('admin'));
        Livewire::test(ListCompanyExpenses::class)
            ->callTableAction('approve', $expense);

        $this->assertSame('approved', $expense->fresh()->status);
        $this->assertSame(600.0, $this->balanceOf($treasury));
    }
}
