<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public string $token;

    public function __construct(string $token)
    {
        $this->token = $token;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = $notifiable->getEmailForPasswordReset();
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $email,
        ], false));

        $expireMinutes = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60);
        $userName = $notifiable->participantProfile?->full_name
            ?? $notifiable->studentProfile?->full_name
            ?? $notifiable->employeeProfile?->full_name
            ?? $notifiable->username
            ?? 'Pengguna';

        return (new MailMessage)
            ->subject('Reset Password Akun - Portal Magang BPS Kota Malang')
            ->view('emails.reset-password', [
                'userName' => $userName,
                'email' => $email,
                'resetUrl' => $resetUrl,
                'expireMinutes' => $expireMinutes,
            ]);
    }
}
