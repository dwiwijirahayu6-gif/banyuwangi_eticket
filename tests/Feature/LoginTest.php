<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_login_redirects_to_role_dashboard_with_success_feedback(): void
    {
        $user = User::factory()->create([
            'role' => 'super_admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->followingRedirects()
            ->post(route('login'), [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertOk()
            ->assertSee('Login berhasil. Selamat datang kembali.');

        $this->assertAuthenticatedAs($user);
    }

    public function test_customer_login_shows_confirmation_and_account_controls_on_home_page(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'status' => 'active',
        ]);

        $this->followingRedirects()
            ->post(route('login'), [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertOk()
            ->assertSee('Login berhasil. Selamat datang kembali.')
            ->assertSee('Halo, '.$user->name)
            ->assertSee('Keluar')
            ->assertDontSee('Login/Daftar');

        $this->assertAuthenticatedAs($user);
    }

    public function test_failed_login_shows_feedback_on_login_page(): void
    {
        $this->followingRedirects()
            ->from(route('login'))
            ->post(route('login'), [
                'email' => 'unknown@example.test',
                'password' => 'wrong-password',
            ])
            ->assertOk()
            ->assertSee('Surel atau kata sandi tidak sesuai.');
    }

    public function test_login_page_has_a_password_visibility_toggle(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('id="login-password" type="password"', false)
            ->assertSee('id="toggle-login-password"', false)
            ->assertSee('Tampilkan', false);
    }
}
