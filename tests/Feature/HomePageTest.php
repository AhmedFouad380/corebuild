<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private function clientUser(): User
    {
        $user = User::factory()->create(['email' => 'client@example.com', 'password' => 'secret-pass']);
        $user->assignRole('client');
        Client::create(['name' => 'عميل', 'phone' => '0100000000', 'user_id' => $user->id]);

        return $user;
    }

    public function test_guests_get_the_landing_page_with_the_client_login_form(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('من غير مفاجآت', false)
            ->assertSee(route('client.login'), false)
            ->assertSee(url('/admin/login'), false);
    }

    public function test_a_client_signs_in_from_the_home_page_and_lands_in_the_portal(): void
    {
        $user = $this->clientUser();

        $this->post(route('client.login'), ['email' => 'client@example.com', 'password' => 'secret-pass'])
            ->assertRedirect(url('/client'));

        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertSee('افتح مشروعك');
    }

    public function test_a_wrong_password_comes_back_to_the_form_with_a_message(): void
    {
        $this->clientUser();

        $this->post(route('client.login'), ['email' => 'client@example.com', 'password' => 'nope'])
            ->assertRedirect(route('home').'#login')
            ->assertSessionHasErrors(['email'], null, 'clientLogin');

        $this->assertGuest();
        $this->get('/')->assertSee('الإيميل أو كلمة السر مش صح.');
    }

    public function test_staff_cannot_use_the_client_form(): void
    {
        $staff = User::factory()->create(['email' => 'pm@example.com', 'password' => 'secret-pass']);
        $staff->assignRole('admin');

        $this->post(route('client.login'), ['email' => 'pm@example.com', 'password' => 'secret-pass'])
            ->assertRedirect(route('home').'#login');

        $this->assertGuest();
    }

    public function test_attempts_are_limited(): void
    {
        $this->clientUser();
        RateLimiter::clear('client-login:client@example.com|127.0.0.1');

        foreach (range(1, 5) as $i) {
            $this->post(route('client.login'), ['email' => 'client@example.com', 'password' => 'nope']);
        }

        $this->post(route('client.login'), ['email' => 'client@example.com', 'password' => 'secret-pass']);
        $this->assertGuest();
        $this->get('/')->assertSee('محاولات كتير');
    }
}
