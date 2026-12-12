<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\BuildsFinanceFixtures;
use Tests\TestCase;

class ProfilePageTest extends TestCase
{
    use BuildsFinanceFixtures, RefreshDatabase;

    public function test_the_profile_page_opens_inside_the_panel_with_a_summary_card(): void
    {
        $user = $this->userWithRole('supervisor');
        $user->update(['job_title' => 'مهندس موقع أول']);
        $this->actingAs($user);

        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('مهندس موقع أول')
            ->assertSee('مشروع تقدر تشوفه')
            ->assertSee('tb-now', escape: false);
    }

    public function test_the_user_updates_details_and_needs_the_current_password_to_change_it(): void
    {
        $user = $this->userWithRole('supervisor');
        $user->update(['password' => Hash::make('old-secret-123')]);
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'أحمد', 'job_title' => 'مدير موقع', 'phone' => '01000000000'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['أحمد', 'مدير موقع', '01000000000'], array_values($user->fresh()->only('name', 'job_title', 'phone')));

        Livewire::test(EditProfile::class)
            ->fillForm(['password' => 'New-secret-456!', 'passwordConfirmation' => 'New-secret-456!'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword' => 'required']);

        Livewire::test(EditProfile::class)
            ->fillForm(['currentPassword' => 'wrong', 'password' => 'New-secret-456!', 'passwordConfirmation' => 'New-secret-456!'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        Livewire::test(EditProfile::class)
            ->fillForm(['currentPassword' => 'old-secret-123', 'password' => 'New-secret-456!', 'passwordConfirmation' => 'New-secret-456!'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('New-secret-456!', $user->fresh()->password));
    }
}
