<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_links_to_password_reset_request(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'));
    }

    public function test_forgot_password_page_is_rendered(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Atur Ulang Kata Sandi');
    }

    public function test_registered_email_receives_a_password_reset_notification(): void
    {
        $user = User::factory()->create();
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas(
                'success',
                'Jika alamat email terdaftar, tautan reset akan dikirim apabila permintaan tidak sedang dalam masa tunggu.',
            );

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas(
                'success',
                'Jika alamat email terdaftar, tautan reset akan dikirim apabila permintaan tidak sedang dalam masa tunggu.',
            );

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_unregistered_email_gets_the_same_generic_response_without_notification(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas(
                'success',
                'Jika alamat email terdaftar, tautan reset akan dikirim apabila permintaan tidak sedang dalam masa tunggu.',
            );

        Notification::assertNothingSent();
    }

    public function test_invalid_email_is_rejected_with_feedback(): void
    {
        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'invalid-email'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors([
                'email' => 'Masukkan alamat email yang valid.',
            ]);
    }

    public function test_valid_reset_token_changes_password_and_is_invalidated(): void
    {
        $this->travelTo('2026-12-13 10:00:00');
        $user = User::factory()->create();
        $oldPasswordHash = $user->password;
        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Buat Kata Sandi Baru')
            ->assertSee('name="email" value="'.$user->email.'"', false);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'FreshPassword#2026',
            'password_confirmation' => 'FreshPassword#2026',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $this->assertNotSame($oldPasswordHash, $user->fresh()->password);
        $this->assertTrue(Hash::check('FreshPassword#2026', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_invalid_reset_token_does_not_change_password(): void
    {
        $user = User::factory()->create();
        $oldPasswordHash = $user->password;

        $this->post(route('password.store'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'FreshPassword#2026',
            'password_confirmation' => 'FreshPassword#2026',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'email' => 'Tautan reset tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.',
            ]);

        $this->assertSame($oldPasswordHash, $user->fresh()->password);
    }

    public function test_expired_reset_token_does_not_change_password(): void
    {
        $this->travelTo('2026-12-13 10:00:00');
        $user = User::factory()->create();
        $oldPasswordHash = $user->password;
        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'FreshPassword#2026',
            'password_confirmation' => 'FreshPassword#2026',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'email' => 'Tautan reset tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.',
            ]);

        $this->assertSame($oldPasswordHash, $user->fresh()->password);
    }

    public function test_mismatched_password_confirmation_does_not_change_password(): void
    {
        $user = User::factory()->create();
        $oldPasswordHash = $user->password;
        $token = Password::createToken($user);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'FreshPassword#2026',
            'password_confirmation' => 'DifferentPassword#2026',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'password' => 'Konfirmasi kata sandi baru tidak cocok.',
            ]);

        $this->assertSame($oldPasswordHash, $user->fresh()->password);
    }
}
