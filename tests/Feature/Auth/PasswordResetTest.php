<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_page_is_accessible_to_guests(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertSee('Lupa Password');
    }

    public function test_sends_reset_password_notification_for_registered_email(): void
    {
        Notification::fake();

        $user = User::factory()->calonPeserta()->create([
            'email' => 'peserta.reset@example.test',
        ]);

        $this->post('/forgot-password', [
            'email' => 'peserta.reset@example.test',
        ])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_rejects_unregistered_email_on_forgot_password(): void
    {
        Notification::fake();

        $this->from('/forgot-password')
            ->post('/forgot-password', [
                'email' => 'tidak.ada@example.test',
            ])
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }

    public function test_user_can_reset_password_with_valid_token_and_login_with_new_password(): void
    {
        $user = User::factory()->calonPeserta()->create([
            'username' => 'peserta_lupa',
            'email' => 'peserta.lupa@example.test',
            'password' => Hash::make('oldpass123'),
        ]);

        $token = Password::createToken($user);

        $this->get("/reset-password/{$token}?email={$user->email}")
            ->assertOk()
            ->assertSee('Buat Password Baru');

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
    }

    public function test_rejects_reset_with_invalid_token(): void
    {
        $user = User::factory()->calonPeserta()->create([
            'email' => 'peserta.invalid@example.test',
            'password' => Hash::make('oldpass123'),
        ]);

        $this->from('/reset-password/token-salah')
            ->post('/reset-password', [
                'token' => 'token-salah',
                'email' => $user->email,
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ])
            ->assertRedirect('/reset-password/token-salah')
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('oldpass123', $user->fresh()->password));
    }

    public function test_validates_password_confirmation_on_reset(): void
    {
        $user = User::factory()->calonPeserta()->create([
            'email' => 'peserta.mismatch@example.test',
        ]);
        $token = Password::createToken($user);

        $this->from("/reset-password/{$token}")
            ->post('/reset-password', [
                'token' => $token,
                'email' => $user->email,
                'password' => 'newpass123',
                'password_confirmation' => 'berbeda123',
            ])
            ->assertRedirect("/reset-password/{$token}")
            ->assertSessionHasErrors('password');
    }
}
