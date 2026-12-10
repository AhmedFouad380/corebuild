<?php

namespace Tests\Feature;

use App\Enums\TreasuryPurpose;
use App\Exceptions\BusinessRuleException;
use App\Models\Payroll;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\Treasury;
use App\Models\TreasuryTransaction;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    public function test_migration_seeds_permissions_and_admin_gets_all_of_them(): void
    {
        $admin = Role::findByName('admin');

        $this->assertGreaterThan(40, $admin->permissions()->count());
        $this->assertTrue($admin->hasPermissionTo('approve_company_expenses'));
        $this->assertTrue(Role::findByName('supervisor')->hasPermissionTo('submit_subphases'));
    }

    public function test_panel_is_for_staff_only(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($this->userWithRole('worker')->canAccessPanel($panel));
        $this->assertFalse($this->userWithRole('client')->canAccessPanel($panel));
        $this->assertFalse(User::factory()->create()->canAccessPanel($panel));
    }

    public function test_resources_follow_role_permissions(): void
    {
        $supervisor = $this->userWithRole('supervisor');

        $this->assertTrue($supervisor->can('viewAny', Project::class));
        $this->assertFalse($supervisor->can('create', Project::class));
        $this->assertFalse($supervisor->can('viewAny', Treasury::class));
        $this->assertFalse($supervisor->can('viewAny', Payroll::class));
        $this->assertFalse($supervisor->can('deleteAny', ProjectExpense::class));
    }

    public function test_nobody_can_edit_the_ledger_or_their_own_account_deletion(): void
    {
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin);
        $this->makeTreasury(TreasuryPurpose::CompanyMain, 1_000);
        $transaction = TreasuryTransaction::first();

        $this->assertTrue($admin->can('viewAny', TreasuryTransaction::class));
        $this->assertFalse($admin->can('create', TreasuryTransaction::class));
        $this->assertFalse($admin->can('update', $transaction));
        $this->assertFalse($admin->can('delete', $transaction));
        $this->assertFalse($admin->can('delete', $admin));
        $this->assertFalse($admin->can('delete', Role::findByName('admin')));
    }

    public function test_supervisor_cannot_approve_expenses(): void
    {
        $this->makeTreasury(TreasuryPurpose::ClientCustody);
        $supervisor = $this->userWithRole('supervisor');
        $this->actingAs($supervisor);
        $project = $this->makeProject();
        $project->phases()->create(['name' => 'تأسيس', 'supervisor_id' => $supervisor->id]);

        $base = [
            'project_id' => $project->id,
            'title' => 'خامات',
            'expense_date' => now(),
            'amount' => 1_000,
            'payment_source' => 'client_custody',
        ];

        // Without a status, the expense waits for review instead of the DB default "approved".
        $expense = ProjectExpense::create($base);
        $this->assertSame('pending_review', $expense->status);

        $this->assertThrows(fn () => ProjectExpense::create($base + ['status' => 'approved']), BusinessRuleException::class);
        $this->assertThrows(fn () => $expense->update(['status' => 'approved']), BusinessRuleException::class);
    }

    public function test_panel_pages_are_protected(): void
    {
        $this->actingAs($this->userWithRole('supervisor'))
            ->get('/admin/treasuries')
            ->assertForbidden();

        $this->actingAs($this->userWithRole('admin'))
            ->get('/admin/treasuries')
            ->assertOk();
    }
}
